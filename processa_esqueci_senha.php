<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/password-reset.php';

startSecureSession();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: esqueci_senha.php');
    exit;
}

requireValidCsrf();

$email = filter_var(trim((string) ($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
if (!$email) {
    header('Location: esqueci_senha.php?erro=' . rawurlencode('Confira o e-mail: algo como nome@email.com.'));
    exit;
}

$inicio = microtime(true);
try {
    msResetRequest(getDBConnection(), $email);
} catch (Throwable $e) {
    error_log('Falha na recuperação de senha: ' . $e->getMessage());
}

// Same answer and about the same wait whether or not the e-mail has an account.
$restante = 0.9 - (microtime(true) - $inicio);
if ($restante > 0) {
    usleep((int) ($restante * 1_000_000));
}

header('Location: esqueci_senha.php?enviado=1');
exit;
