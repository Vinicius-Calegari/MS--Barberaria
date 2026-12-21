<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/auth-view.php';
require_once __DIR__ . '/config/password-reset.php';

startSecureSession();

// The link from the e-mail: keep the token in the session and drop it from the
// address bar, so it does not stay in the history or get shared by accident.
if (isset($_GET['token'])) {
    $_SESSION['reset_token'] = (string) $_GET['token'];
    header('Location: redefinir_senha.php');
    exit;
}

$token = (string) ($_SESSION['reset_token'] ?? '');
$conta = null;
if ($token !== '') {
    try {
        $conta = msResetFind(getDBConnection(), $token);
    } catch (Throwable $e) {
        error_log('Falha ao abrir link de senha: ' . $e->getMessage());
    }
}
$erro = trim((string) ($_GET['erro'] ?? ''));

authShellStart('Nova senha | MS Barbearia', 'Criar uma senha nova');
?>
      <?php if (!$conta): ?>
        <h2>Esse link não vale mais</h2>
        <p class="auth2__lead">Ele já foi usado ou passou de <?= MS_RESET_MINUTOS ?> minutos. Peça outro e ele chega em alguns minutos.</p>
        <a class="auth2__submit auth2__submit--link" href="esqueci_senha.php"><span class="auth2__submit-label">Pedir novo link</span></a>
        <p class="auth2__alt"><a class="link" href="login.php">Voltar para Entrar</a></p>
      <?php else: ?>
        <h2>Crie uma senha nova</h2>
        <p class="auth2__lead">Para a conta <strong><?= siteE((string) $conta['email']) ?></strong>.</p>
        <div class="auth2__alert" role="alert"<?= $erro === '' ? ' hidden' : '' ?>><?= siteE($erro) ?></div>
        <form action="processa_redefinir_senha.php" method="POST" autocomplete="on" novalidate data-plain>
          <?= csrfField() ?>
          <input type="email" name="usuario" value="<?= siteE((string) $conta['email']) ?>" autocomplete="username" hidden>
          <?php authPasswordPair('nova', 'Senha nova'); ?>
          <?php authSubmit('Salvar senha'); ?>
        </form>
      <?php endif; ?>
<?php
authShellEnd();
