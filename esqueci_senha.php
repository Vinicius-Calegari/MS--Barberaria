<?php

declare(strict_types=1);

require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/auth-view.php';
require_once __DIR__ . '/config/password-reset.php';

startSecureSession();

$enviado = isset($_GET['enviado']);
$erro = trim((string) ($_GET['erro'] ?? ''));

authShellStart('Esqueci minha senha | MS Barbearia', 'Recuperar a senha');
?>
      <?php if ($enviado): ?>
        <h2>Confira seu e-mail</h2>
        <p class="auth2__lead">Se esse e-mail tiver cadastro aqui, o link para criar uma senha nova chega em alguns minutos.</p>
        <div class="auth2__alert auth2__alert--ok" role="status">O link vale por <?= MS_RESET_MINUTOS ?> minutos. Se não aparecer, olhe a caixa de spam.</div>
        <p class="auth2__alt">Não chegou? <a class="link" href="esqueci_senha.php">Pedir de novo</a></p>
        <p class="auth2__alt"><a class="link" href="login.php">Voltar para Entrar</a></p>
      <?php else: ?>
        <h2>Esqueceu a senha?</h2>
        <p class="auth2__lead">Digite o e-mail do seu cadastro. Mandamos um link para você criar uma senha nova.</p>
        <div class="auth2__alert" role="alert"<?= $erro === '' ? ' hidden' : '' ?>><?= siteE($erro) ?></div>
        <form action="processa_esqueci_senha.php" method="POST" autocomplete="on" novalidate data-plain>
          <?= csrfField() ?>
          <?php authField('reset-email', 'email', 'E-mail', ['type' => 'email', 'autocomplete' => 'email', 'placeholder' => 'voce@email.com', 'required' => true]); ?>
          <?php authSubmit('Enviar link'); ?>
        </form>
        <p class="auth2__alt">Lembrou? <a class="link" href="login.php">Voltar para Entrar</a></p>
      <?php endif; ?>
<?php
authShellEnd();
