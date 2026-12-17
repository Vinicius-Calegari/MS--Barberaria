<?php
declare(strict_types=1);
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/site-layout.php';
startSecureSession();
if (isset($_SESSION['usuario']['id'])) { header('Location: agendamento.php'); exit; }
$erro = trim((string) ($_GET['erro'] ?? ''));
siteHead('Criar conta | MS Barbearia', '', false);
siteHeader('entrar');
?>
<main class="auth">
  <?php [$foto, $alt] = msFoto('cadastro'); ?>
  <div class="auth__photo"><img src="<?= siteE($foto) ?>" alt="<?= siteE($alt) ?>"></div>
  <div class="auth__form">
    <div class="auth__card">
      <h1>Criar conta</h1>
      <p>Uma vez só. Depois é escolher o horário e pronto. Usamos seus dados apenas para os seus agendamentos.</p>
      <?php if ($erro !== ''): ?><div class="alert alert--err" role="alert"><?= siteE($erro) ?></div><?php endif; ?>
      <form action="processa_cadastro.php" method="POST" autocomplete="on">
        <?= csrfField() ?>
        <div class="field"><label for="nome">Nome</label><input class="control" id="nome" name="nome" maxlength="100" autocomplete="name" required></div>
        <div class="field"><label for="email">E-mail</label><input class="control" type="email" id="email" name="email" autocomplete="email" required></div>
        <div class="field"><label for="telefone">WhatsApp</label><input class="control" type="tel" id="telefone" name="telefone" inputmode="tel" autocomplete="tel" placeholder="(31) 99999-9999" required></div>
        <div class="two">
          <div class="field"><label for="senha">Senha</label><input class="control" type="password" id="senha" name="senha" minlength="8" autocomplete="new-password" required><small class="muted">Pelo menos 8 caracteres.</small></div>
          <div class="field"><label for="confirmar_senha">Repita a senha</label><input class="control" type="password" id="confirmar_senha" name="confirmar_senha" minlength="8" autocomplete="new-password" required></div>
        </div>
        <button class="btn btn--red btn--block" type="submit">Criar conta e continuar</button>
      </form>
      <p class="auth__alt">Já tem conta? <a class="link" href="login.php">Entrar</a></p>
    </div>
  </div>
</main>
<?php siteFooter(); ?>
