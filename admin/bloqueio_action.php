<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/commerce.php';
require_once __DIR__ . '/../config/blocks.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
requireValidCsrf();

$volta = 'bloqueios.php';
$acao = (string) ($_POST['acao'] ?? '');

try {
    $pdo = getDBConnection();

    if ($acao === 'criar') {
        $tz = new DateTimeZone('America/Sao_Paulo');
        $data = trim((string) ($_POST['data'] ?? ''));
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d', $data, $tz);
        if (!$dia || $dia->format('Y-m-d') !== $data) msRedirect($volta, 'erro', 'Escolha a data.');
        if ($dia < new DateTimeImmutable('today', $tz)) msRedirect($volta, 'erro', 'Escolha hoje ou uma data futura.');

        if (isset($_POST['dia_todo'])) {
            [$ini, $fim] = [MS_ABRE, MS_FECHA];
        } else {
            $ini = filter_var($_POST['hora_inicio'] ?? null, FILTER_VALIDATE_INT);
            $fim = filter_var($_POST['hora_fim'] ?? null, FILTER_VALIDATE_INT);
            if ($ini === false || $fim === false || $ini < MS_ABRE || $fim > MS_FECHA || $fim <= $ini) {
                msRedirect($volta, 'erro', 'O horário final precisa ser depois do inicial.');
            }
        }
        $motivo = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($_POST['motivo'] ?? '')) ?? ''), 0, 120);

        $pdo->prepare('INSERT INTO ms_bloqueios (data, hora_inicio, hora_fim, motivo) VALUES (?, ?, ?, ?)')
            ->execute([$data, $ini, $fim, $motivo]);

        $st = $pdo->prepare("SELECT COUNT(*) FROM agendamentos WHERE DATE(data_agendamento) = ? AND HOUR(data_agendamento) >= ? AND HOUR(data_agendamento) < ? AND status <> 'cancelado'");
        $st->execute([$data, $ini, $fim]);
        $marcados = (int) $st->fetchColumn();

        $msg = 'Horários bloqueados: ' . $dia->format('d/m') . ', ' . mb_strtolower(msBlockLabel($ini, $fim)) . '.';
        if ($marcados > 0) {
            $msg .= ' Atenção: ' . $marcados . ($marcados === 1 ? ' cliente já tinha marcado' : ' clientes já tinham marcado') . ' nesse horário. Veja abaixo e avise.';
        }
        msRedirect($volta, 'sucesso', $msg);
    }

    if ($acao === 'remover') {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if (!$id) msRedirect($volta, 'erro', 'Bloqueio inválido.');
        $pdo->prepare('DELETE FROM ms_bloqueios WHERE id = ?')->execute([$id]);
        msRedirect($volta, 'sucesso', 'Horários liberados. Os clientes já podem marcar.');
    }

    msRedirect($volta, 'erro', 'Ação inválida.');
} catch (Throwable $e) {
    error_log('Erro em bloqueio de horários: ' . $e->getMessage());
    msRedirect($volta, 'erro', 'Não foi possível salvar. Tente de novo.');
}
