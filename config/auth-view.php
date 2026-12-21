<?php

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/site-layout.php';

/*
 * Sign in and sign up share one screen (css/auth.css + js/auth.js).
 * login.php and cadastro.php both render it; $mode only picks the panel shown
 * first. Without JavaScript each form still posts to its own handler and the
 * switch links open the other page, so nothing depends on the script.
 */

function authField(string $id, string $name, string $label, array $attrs = [], string $kind = 'text'): void
{
    $type = $attrs['type'] ?? 'text';
    unset($attrs['type']);
    $extra = '';
    foreach ($attrs as $key => $value) {
        $extra .= $value === true ? ' ' . $key : ' ' . $key . '="' . siteE((string) $value) . '"';
    }
    $isPass = $kind === 'pass';
    ?>
    <div class="float<?= $isPass ? ' float--pass' : '' ?>">
      <input class="float__input" type="<?= siteE($type) ?>" id="<?= siteE($id) ?>" name="<?= siteE($name) ?>" data-kind="<?= siteE($kind) ?>" aria-describedby="<?= siteE($id) ?>-msg"<?= $extra ?><?= isset($attrs['placeholder']) ? '' : ' placeholder=" "' ?>>
      <label class="float__label" for="<?= siteE($id) ?>"><?= siteE($label) ?></label>
      <?php if ($isPass): ?>
        <button class="float__peek" type="button" data-peek="<?= siteE($id) ?>" aria-controls="<?= siteE($id) ?>" aria-pressed="false" aria-label="Mostrar senha"><i class="fa-regular fa-eye" aria-hidden="true"></i></button>
      <?php endif; ?>
      <small class="float__msg" id="<?= siteE($id) ?>-msg"></small>
    </div>
    <?php
}

function authSubmit(string $label): void
{
    ?>
    <button class="auth2__submit" type="submit">
      <span class="auth2__submit-label"><?= siteE($label) ?></span>
      <span class="auth2__submit-done" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/></svg>Pronto</span>
    </button>
    <?php
}


/** The two "new password" fields with their live checks. */
function authPasswordPair(string $prefix, string $label = 'Senha'): void
{
    ?>
              <div class="auth2__two">
                <?php authField($prefix . '-senha', 'senha', $label, ['type' => 'password', 'minlength' => '8', 'autocomplete' => 'new-password', 'required' => true, 'data-pass' => 'new'], 'pass'); ?>
                <?php authField($prefix . '-confirmar', 'confirmar_senha', 'Repita a senha', ['type' => 'password', 'minlength' => '8', 'autocomplete' => 'new-password', 'required' => true, 'data-pass' => 'repeat'], 'pass'); ?>
              </div>
              <ul class="auth2__checks">
                <li data-check="len"><i aria-hidden="true"></i>Pelo menos 8 caracteres</li>
                <li data-check="match"><i aria-hidden="true"></i>As duas senhas iguais</li>
              </ul>
    <?php
}

/** Opens an account screen: header, the turning poles and the glass card. */
function authShellStart(string $title, string $h1, string $mode = ''): void
{
    siteHead($title, '', false, ['css/auth.css?v=11']);
    siteHeader('entrar');
    ?>
<main class="auth2" data-auth<?= $mode !== '' ? ' data-mode="' . siteE($mode) . '"' : '' ?>>
  <div class="auth2__bg" aria-hidden="true">
    <div class="pole pole--far"><div class="pole__turn"></div></div>
    <div class="pole pole--near"><div class="pole__turn"></div></div>
  </div>

  <div class="auth2__side">
    <h1 class="sr-only"><?= siteE($h1) ?></h1>
    <div class="auth2__form" data-card>
    <?php
}

function authShellEnd(): void
{
    ?>
      <p class="sr-only" data-status aria-live="polite"></p>
    </div>
  </div>
</main>
<script src="js/auth.js?v=6" defer></script>
<?php
    siteFooter();
}

function authPage(string $mode): void
{
    $mode = $mode === 'cadastro' ? 'cadastro' : 'login';
    $erro = trim((string) ($_GET['erro'] ?? ''));
    $aviso = trim((string) ($_GET['aviso'] ?? ''));
    $erros = ['login' => $mode === 'login' ? $erro : '', 'cadastro' => $mode === 'cadastro' ? $erro : ''];

    authShellStart($mode === 'login' ? 'Entrar | MS Barbearia' : 'Criar conta | MS Barbearia', 'Sua conta na MS Barbearia', $mode);
    ?>
      <div class="auth2__switch" role="tablist" aria-label="Entrar ou criar conta">
        <a href="login.php" role="tab" id="tab-login" aria-controls="painel-login" aria-selected="<?= $mode === 'login' ? 'true' : 'false' ?>" data-go="login">Entrar</a>
        <a href="cadastro.php" role="tab" id="tab-cadastro" aria-controls="painel-cadastro" aria-selected="<?= $mode === 'cadastro' ? 'true' : 'false' ?>" data-go="cadastro">Criar conta</a>
        <span class="auth2__switch-line" aria-hidden="true"></span>
      </div>

      <div class="auth2__viewport" data-viewport>
        <div class="auth2__track">
          <section class="auth2__panel" id="painel-login" role="tabpanel" aria-labelledby="tab-login" data-panel="login"<?= $mode === 'login' ? '' : ' inert aria-hidden="true"' ?>>
            <h2>Marque seu horário</h2>
            <p class="auth2__lead">Entre com o e-mail e a senha do seu cadastro.</p>
            <?php if ($aviso !== '' && $mode === 'login'): ?>
              <div class="auth2__alert auth2__alert--ok" role="status"><?= siteE($aviso) ?></div>
            <?php endif; ?>
            <div class="auth2__alert" role="alert"<?= $erros['login'] === '' ? ' hidden' : '' ?>><?= siteE($erros['login']) ?></div>
            <form action="processa_login.php" method="POST" autocomplete="on" novalidate data-form="login">
              <?= csrfField() ?>
              <?php authField('login-email', 'email', 'E-mail', ['type' => 'email', 'autocomplete' => 'email', 'placeholder' => 'voce@email.com', 'required' => true]); ?>
              <?php authField('login-senha', 'senha', 'Senha', ['type' => 'password', 'autocomplete' => 'current-password', 'required' => true], 'pass'); ?>
              <p class="auth2__forgot"><a class="link" href="esqueci_senha.php">Esqueci minha senha</a></p>
              <?php authSubmit('Entrar'); ?>
            </form>
            <p class="auth2__alt">Primeira vez aqui? <a class="link" href="cadastro.php" data-go="cadastro">Criar conta</a></p>
          </section>

          <section class="auth2__panel" id="painel-cadastro" role="tabpanel" aria-labelledby="tab-cadastro" data-panel="cadastro"<?= $mode === 'cadastro' ? '' : ' inert aria-hidden="true"' ?>>
            <h2>Crie sua conta</h2>
            <p class="auth2__lead">Seus dados ficam só para os seus agendamentos.</p>
            <div class="auth2__alert" role="alert"<?= $erros['cadastro'] === '' ? ' hidden' : '' ?>><?= siteE($erros['cadastro']) ?></div>
            <form action="processa_cadastro.php" method="POST" autocomplete="on" novalidate data-form="cadastro">
              <?= csrfField() ?>
              <?php authField('cad-nome', 'nome', 'Nome', ['maxlength' => '100', 'autocomplete' => 'name', 'placeholder' => 'Como podemos te chamar?', 'required' => true]); ?>
              <?php authField('cad-email', 'email', 'E-mail', ['type' => 'email', 'autocomplete' => 'email', 'placeholder' => 'voce@email.com', 'required' => true]); ?>
              <?php authField('cad-telefone', 'telefone', 'WhatsApp', ['type' => 'tel', 'inputmode' => 'tel', 'autocomplete' => 'tel', 'placeholder' => '(31) 99999-9999', 'required' => true]); ?>
              <?php authPasswordPair('cad'); ?>
              <?php authSubmit('Criar conta'); ?>
            </form>
            <p class="auth2__alt">Já tem conta? <a class="link" href="login.php" data-go="login">Entrar</a></p>
          </section>
        </div>
      </div>
    <?php
    authShellEnd();
}
