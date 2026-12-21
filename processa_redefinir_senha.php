<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/password-reset.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: redefinir_senha.php');
    exit;
}

requireValidCsrf();

$voltar = static function (string $msg): void {
    header('Location: redefinir_senha.php?erro=' . rawurlencode($msg));
    exit;
};

$senha = (string) ($_POST['senha'] ?? '');
$confirmar = (string) ($_POST['confirmar_senha'] ?? '');
if (strlen($senha) < 8) {
    $voltar('Use pelo menos 8 caracteres.');
}
if ($senha !== $confirmar) {
    $voltar('As senhas não estão iguais.');
}

try {
    $pdo = getDBConnection();
    $conta = msResetFind($pdo, (string) ($_SESSION['reset_token'] ?? ''));
    if (!$conta) {
        // The page shows "link no longer valid" with a way to ask for another.
        header('Location: redefinir_senha.php');
        exit;
    }

    msResetApply($pdo, $conta, $senha);
    unset($_SESSION['reset_token']);

    session_regenerate_id(true);
    $_SESSION['usuario'] = [
        'id' => (int) $conta['id'],
        'nome' => $conta['nome'],
        'email' => $conta['email'],
    ];
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    header('Location: agendamento.php?sucesso=' . rawurlencode('Senha trocada. Você já está na sua conta.'));
    exit;
} catch (Throwable $e) {
    error_log('Falha ao trocar a senha: ' . $e->getMessage());
    $voltar('Não conseguimos salvar agora. Tente de novo em instantes.');
}
