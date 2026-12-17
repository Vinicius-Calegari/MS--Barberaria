<?php
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/loyalty.php';

startSecureSession();

if (!isset($_SESSION['usuario'])) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

requireValidCsrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
if (!$id) {
    header('Location: agendamento.php?erro=Agendamento inválido');
    exit;
}

try {
    $pdo = getDBConnection();
    $pdo->beginTransaction();
    $stmt = $pdo->prepare("UPDATE agendamentos SET status = 'cancelado' WHERE id = ? AND usuario_id = ? AND status <> 'cancelado'");
    $stmt->execute([$id, (int) $_SESSION['usuario']['id']]);

    if ($stmt->rowCount() !== 1) {
        $pdo->rollBack();
        header('Location: agendamento.php?erro=' . rawurlencode('Agendamento não encontrado.'));
        exit;
    }
    // Coins paid for this booking go back to the client; the coupon use is released.
    msCoinsUndoBooking($pdo, (int) $id);
    $pdo->commit();

    header('Location: agendamento.php?sucesso=' . rawurlencode('Agendamento cancelado com sucesso'));
    exit;
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Falha ao cancelar agendamento: ' . $e->getMessage());
    header('Location: agendamento.php?erro=Erro ao cancelar agendamento');
    exit;
}
