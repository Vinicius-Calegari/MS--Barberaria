<?php

declare(strict_types=1);

/*
 * Free slots as JSON, for the home page ("hoje ainda tem") and the booking
 * page's time buttons. Same rules as buscar-horarios.php: one barber, slots
 * on the hour from 09:00 to 18:00, past and booked slots are not free.
 *
 * GET horarios.php?data=YYYY-MM-DD   -> that day
 * GET horarios.php?proximo=1         -> today, or the next day with a free slot (up to 7 days)
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/blocks.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = new DateTimeImmutable('today', $tz);
$agora = new DateTimeImmutable('now', $tz);
$barbeiro = 'MS Barbearia';

function diaLivre(PDO $pdo, DateTimeImmutable $dia, DateTimeImmutable $agora, string $barbeiro, DateTimeZone $tz): array
{
    $stmt = $pdo->prepare(
        "SELECT DATE_FORMAT(data_agendamento, '%H:%i') AS horario
         FROM agendamentos
         WHERE barbeiro = ? AND data_agendamento >= ? AND data_agendamento < ? AND status <> 'cancelado'"
    );
    $stmt->execute([$barbeiro, $dia->format('Y-m-d 00:00:00'), $dia->modify('+1 day')->format('Y-m-d 00:00:00')]);
    $ocupados = array_fill_keys(array_column($stmt->fetchAll(), 'horario'), true);
    $bloqueados = msBlockedSlots($pdo, $dia->format('Y-m-d'));

    $horarios = [];
    for ($h = MS_ABRE; $h < MS_FECHA; $h++) {
        $horario = sprintf('%02d:00', $h);
        $instante = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $dia->format('Y-m-d') . ' ' . $horario, $tz);
        $estado = isset($ocupados[$horario]) ? 'ocupado'
            : ($instante <= $agora ? 'passou'
            : (array_key_exists($horario, $bloqueados) ? 'fechado' : 'livre'));
        $horarios[] = ['horario' => $horario, 'estado' => $estado];
    }
    return $horarios;
}

try {
    $pdo = getDBConnection();

    if (isset($_GET['proximo'])) {
        for ($i = 0; $i < 7; $i++) {
            $dia = $hoje->modify("+{$i} day");
            $horarios = diaLivre($pdo, $dia, $agora, $barbeiro, $tz);
            $livres = array_values(array_filter($horarios, fn ($h) => $h['estado'] === 'livre'));
            if ($livres) {
                echo json_encode(['data' => $dia->format('Y-m-d'), 'hoje' => $i === 0, 'livres' => array_column($livres, 'horario')]);
                exit;
            }
        }
        echo json_encode(['data' => null, 'hoje' => false, 'livres' => []]);
        exit;
    }

    $data = trim((string) ($_GET['data'] ?? ''));
    $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $data, $tz);
    if (!$dia || $dia->format('Y-m-d') !== $data) {
        http_response_code(400);
        echo json_encode(['erro' => 'Data inválida.']);
        exit;
    }
    if ($dia < $hoje) {
        echo json_encode(['data' => $data, 'horarios' => [], 'erro' => 'Escolha hoje ou uma data futura.']);
        exit;
    }
    echo json_encode(['data' => $data, 'horarios' => diaLivre($pdo, $dia, $agora, $barbeiro, $tz)]);
} catch (PDOException $e) {
    error_log('Falha ao consultar horários: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['erro' => 'Não foi possível consultar os horários agora.']);
}
