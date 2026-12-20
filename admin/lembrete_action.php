<?php
declare(strict_types=1);
// Marks a booking as "reminded" and sends the barber to WhatsApp with the message ready.
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/commerce.php';
require_once __DIR__ . '/../config/blocks.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
requireValidCsrf();

try {
    $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
    if (!$id) msRedirect('lembretes.php', 'erro', 'Agendamento inválido.');
    $pdo = getDBConnection();
    $st = $pdo->prepare("SELECT a.servico, a.data_agendamento, a.status, u.nome, u.telefone
        FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id WHERE a.id = ?");
    $st->execute([$id]);
    $a = $st->fetch();
    if (!$a || $a['status'] === 'cancelado') msRedirect('lembretes.php', 'erro', 'Esse agendamento não está mais ativo.');
    $fone = msTelefoneWhatsapp((string) $a['telefone']);
    if ($fone === '') msRedirect('lembretes.php', 'erro', 'O cliente não tem um telefone válido.');

    $tz = new DateTimeZone('America/Sao_Paulo');
    $dt = new DateTimeImmutable((string) $a['data_agendamento'], $tz);
    $primeiro = explode(' ', trim((string) $a['nome']))[0];
    $quando = $dt->format('Y-m-d') === (new DateTimeImmutable('today', $tz))->format('Y-m-d') ? 'hoje'
        : ($dt->format('Y-m-d') === (new DateTimeImmutable('tomorrow', $tz))->format('Y-m-d') ? 'amanhã'
        : MS_DIAS_SEMANA[(int) $dt->format('w')] . ', dia ' . $dt->format('d/m'));
    $msg = "Oi, {$primeiro}! Aqui é da MS Barbearia. Passando para lembrar do seu horário: {$a['servico']}, {$quando} às " . msHoraCurta($dt->format('H:i')) . ".\n"
        . 'Endereço: ' . msEnderecoLinha() . ".\n"
        . 'Se não puder vir, me avise por aqui para eu liberar o horário. Até lá!';

    $pdo->prepare('UPDATE agendamentos SET lembrete_em = UTC_TIMESTAMP() WHERE id = ?')->execute([$id]);
    header('Location: https://wa.me/' . $fone . '?text=' . rawurlencode($msg));
    exit;
} catch (Throwable $e) {
    error_log('Erro no lembrete: ' . $e->getMessage());
    msRedirect('lembretes.php', 'erro', 'Não foi possível abrir o lembrete. Tente de novo.');
}
