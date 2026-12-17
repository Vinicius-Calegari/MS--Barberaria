<?php
declare(strict_types=1);
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/site-layout.php';
startSecureSession();
if (isset($_SESSION['usuario']['id'])) { header('Location: agendamento.php'); exit; }
$erro = trim((string) ($_GET['erro'] ?? ''));
siteHead('Entrar | MS Barbearia', '', false);
siteHeader('entrar');
?>
<main class="auth">
  <?php [$foto, $alt] = msFoto('login'); ?>
  <div class="auth__photo"><img src="<?= siteE($foto) ?>" alt="<?= siteE($alt) ?>"></div>
  <div class="auth__form">
    <div class="auth__card">
      <h1>Entrar</h1>
      <p>Para marcar e acompanhar seus horários.</p>
      <?php if ($erro !== ''): ?><div class="alert alert--err" role="alert"><?= siteE($erro) ?></div><?php endif; ?>
      <form action="processa_login.php" method="POST" autocomplete="on">
        <?= csrfField() ?>
        <div class="field">
          <label for="email">E-mail</label>
          <input class="control" type="email" name="email" id="email" autocomplete="email" required autofocus>
        </div>
        <div class="field">
          <label for="senha">Senha</label>
          <div style="display:flex;gap:8px">
            <input class="control" type="password" name="senha" id="senha" autocomplete="current-password" required>
            <button class="btn btn--small" type="button" data-toggle-password="senha" aria-pressed="false">Mostrar</button>
          </div>
        </div>
        <button class="btn btn--red btn--block" type="submit">Entrar</button>
      </form>
      <p class="auth__alt">Primeira vez? <a class="link" href="cadastro.php">Criar conta</a></p>
    </div>
  </div>
</main>
<?php siteFooter(); ?>
