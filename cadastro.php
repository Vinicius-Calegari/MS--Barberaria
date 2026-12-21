<?php
declare(strict_types=1);
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/auth-view.php';
startSecureSession();
if (isset($_SESSION['usuario']['id'])) { header('Location: agendamento.php'); exit; }
authPage('cadastro');
