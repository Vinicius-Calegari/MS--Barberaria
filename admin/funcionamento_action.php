<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/commerce.php';
require_once __DIR__ . '/../config/blocks.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
requireValidCsrf();

$volta = 'funcionamento.php';

try {
    $pdo = getDBConnection();

    $dias = [];
    foreach ((array) ($_POST['dias'] ?? []) as $d) {
        $d = filter_var($d, FILTER_VALIDATE_INT);
        if ($d !== false && $d >= 0 && $d <= 6) { $dias[$d] = $d; }
    }
    ksort($dias);
    if (!$dias) msRedirect($volta, 'erro', 'Marque pelo menos um dia de atendimento.');

    $abre = filter_var($_POST['hora_abre'] ?? null, FILTER_VALIDATE_INT);
    $fecha = filter_var($_POST['hora_fecha'] ?? null, FILTER_VALIDATE_INT);
    if ($abre === false || $fecha === false || $abre < 0 || $abre > 22 || $fecha < 1 || $fecha > 24 || $fecha <= $abre) {
        msRedirect($volta, 'erro', 'O horário de fechar precisa ser depois do horário de abrir.');
    }
    $passo = (int) ($_POST['passo'] ?? 30) === 60 ? 60 : 30;

    // WhatsApp: DDD + number, saved with the country code.
    $zap = preg_replace('/\D+/', '', (string) ($_POST['whatsapp'] ?? '')) ?? '';
    if (str_starts_with($zap, '55') && strlen($zap) >= 12) { $zap = substr($zap, 2); }
    if (strlen($zap) < 10 || strlen($zap) > 11) {
        msRedirect($volta, 'erro', 'Informe o WhatsApp com DDD, por exemplo 31 99526-2066.');
    }

    $dados = [
        'dias_abertos' => implode(',', $dias),
        'hora_abre' => (string) $abre,
        'hora_fecha' => (string) $fecha,
        'passo' => (string) $passo,
        'whatsapp' => '55' . $zap,
    ];
    $st = $pdo->prepare('INSERT INTO ms_config (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
    $pdo->beginTransaction();
    foreach ($dados as $chave => $valor) { $st->execute([$chave, $valor]); }
    $pdo->commit();

    // Clients already booked outside the new days or hours keep their booking: warn the barber.
    $hoje = (new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d 00:00:00');
    $marcadores = implode(',', array_fill(0, count($dias), '?'));
    $q = $pdo->prepare("SELECT COUNT(*) FROM agendamentos
        WHERE data_agendamento >= ? AND status <> 'cancelado'
          AND (DAYOFWEEK(data_agendamento) - 1 NOT IN ($marcadores) OR HOUR(data_agendamento) < ? OR HOUR(data_agendamento) >= ?)");
    $q->execute(array_merge([$hoje], array_values($dias), [$abre, $fecha]));
    $fora = (int) $q->fetchColumn();

    $msg = 'Funcionamento salvo. O site já mostra os novos dias e horários.';
    if ($fora > 0) {
        $msg .= ' Atenção: ' . $fora . ($fora === 1 ? ' cliente já tinha marcado' : ' clientes já tinham marcado') . ' fora do novo horário. Veja em Lembretes e avise.';
    }
    msRedirect($volta, 'sucesso', $msg);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Erro ao salvar funcionamento: ' . $e->getMessage());
    msRedirect($volta, 'erro', 'Não foi possível salvar. Tente de novo.');
}
