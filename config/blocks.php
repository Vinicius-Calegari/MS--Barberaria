<?php

declare(strict_types=1);

/*
 * Agenda rules, one place for the whole site.
 *
 * - Opening days and hours come from "Funcionamento" in the admin.
 * - Blocks come from "Bloquear horários" (ms_bloqueios), in whole hours.
 * - Each service takes its own time (servicos.duracao), so a booking occupies
 *   [start, start + duration) and slots are listed every 30 or 60 minutes.
 *
 * All times below are minutes since midnight.
 */

require_once __DIR__ . '/site-config.php';

const MS_BARBEIRO = 'MS Barbearia';

/** Minutes a service takes. Unknown services count as one hour. */
function msDuracaoServico(PDO $pdo, ?string $servico): int
{
    static $mapa = null;
    if ($mapa === null) {
        $mapa = [];
        foreach ($pdo->query('SELECT nome, duracao FROM servicos') as $row) {
            $mapa[(string) $row['nome']] = max(15, (int) $row['duracao']);
        }
    }
    return $servico !== null && isset($mapa[$servico]) ? $mapa[$servico] : 60;
}

/** The shortest active service, used to list slots before a service is picked. */
function msDuracaoMinima(PDO $pdo): int
{
    $min = (int) $pdo->query('SELECT MIN(duracao) FROM servicos WHERE ativo = 1')->fetchColumn();
    return $min >= 15 ? $min : 60;
}

function msDiaAberto(string $data): bool
{
    $dia = (int) (new DateTimeImmutable($data))->format('w');
    return in_array($dia, msDiasAbertos(), true);
}

/** Blocked intervals of a day: [[iniMin, fimMin, motivo], ...]. A closed weekday is blocked all day. */
function msBloqueiosDoDia(PDO $pdo, string $data): array
{
    if (!msDiaAberto($data)) {
        return [[0, 24 * 60, '']];
    }
    $st = $pdo->prepare('SELECT hora_inicio, hora_fim, motivo FROM ms_bloqueios WHERE data = ?');
    $st->execute([$data]);
    $out = [];
    foreach ($st->fetchAll() as $b) {
        $out[] = [(int) $b['hora_inicio'] * 60, (int) $b['hora_fim'] * 60, (string) $b['motivo']];
    }
    return $out;
}

/** Active bookings of a day as intervals: [[iniMin, fimMin], ...]. */
function msReservasDoDia(PDO $pdo, string $data, ?int $ignorarId = null): array
{
    $st = $pdo->prepare(
        "SELECT id, servico, HOUR(data_agendamento) * 60 + MINUTE(data_agendamento) AS ini
         FROM agendamentos
         WHERE barbeiro = ? AND data_agendamento >= ? AND data_agendamento < ? AND status <> 'cancelado'"
    );
    $dia = new DateTimeImmutable($data);
    $st->execute([MS_BARBEIRO, $dia->format('Y-m-d 00:00:00'), $dia->modify('+1 day')->format('Y-m-d 00:00:00')]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        if ($ignorarId !== null && (int) $r['id'] === $ignorarId) {
            continue;
        }
        $ini = (int) $r['ini'];
        $out[] = [$ini, $ini + msDuracaoServico($pdo, (string) $r['servico'])];
    }
    return $out;
}

function msSobrepoe(int $ini, int $fim, array $intervalos): bool
{
    foreach ($intervalos as $i) {
        if ($ini < $i[1] && $fim > $i[0]) {
            return true;
        }
    }
    return false;
}

/**
 * The bookable times of a day for a service: [['horario' => '09:30', 'estado' => 'livre'], ...]
 * estado: livre | ocupado | passou | fechado
 */
function msHorariosDoDia(PDO $pdo, string $data, ?string $servico, DateTimeImmutable $agora, DateTimeZone $tz): array
{
    $duracao = $servico !== null ? msDuracaoServico($pdo, $servico) : msDuracaoMinima($pdo);
    $bloqueios = msBloqueiosDoDia($pdo, $data);
    $reservas = msReservasDoDia($pdo, $data);
    $abre = msAbre() * 60;
    $fecha = msFecha() * 60;

    $horarios = [];
    for ($ini = $abre; $ini < $fecha; $ini += msPasso()) {
        $fim = $ini + $duracao;
        $horario = sprintf('%02d:%02d', intdiv($ini, 60), $ini % 60);
        $instante = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $data . ' ' . $horario, $tz);
        if (msSobrepoe($ini, $fim, $reservas)) {
            $estado = 'ocupado';
        } elseif ($instante !== false && $instante <= $agora) {
            $estado = 'passou';
        } elseif ($fim > $fecha || msSobrepoe($ini, $fim, $bloqueios)) {
            $estado = 'fechado';
        } else {
            $estado = 'livre';
        }
        $horarios[] = ['horario' => $horario, 'estado' => $estado];
    }
    return $horarios;
}

/** "Dia todo", "A partir das 18h", "Das 12h às 14h". */
function msBlockLabel(int $inicio, int $fim): string
{
    if ($inicio <= msAbre() && $fim >= msFecha()) return 'Dia todo';
    if ($fim >= msFecha()) return 'A partir das ' . $inicio . 'h';
    if ($inicio <= msAbre()) return 'Até as ' . $fim . 'h';
    return 'Das ' . $inicio . 'h às ' . $fim . 'h';
}

/** "9h", "9h30" */
function msHoraCurta(string $hhmm): string
{
    [$h, $m] = array_map('intval', explode(':', $hhmm));
    return $m === 0 ? $h . 'h' : sprintf('%dh%02d', $h, $m);
}

/** Clients already booked inside a block (their service may start before it and run into it). */
function msClientesNoIntervalo(PDO $pdo, string $data, int $horaIni, int $horaFim): array
{
    $st = $pdo->prepare(
        "SELECT a.id, a.servico, DATE_FORMAT(a.data_agendamento, '%H:%i') AS hora,
                HOUR(a.data_agendamento) * 60 + MINUTE(a.data_agendamento) AS ini, u.nome, u.telefone
         FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id
         WHERE DATE(a.data_agendamento) = ? AND a.status <> 'cancelado'
         ORDER BY a.data_agendamento"
    );
    $st->execute([$data]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $ini = (int) $r['ini'];
        if (msSobrepoe($ini, $ini + msDuracaoServico($pdo, (string) $r['servico']), [[$horaIni * 60, $horaFim * 60]])) {
            $out[] = $r;
        }
    }
    return $out;
}
