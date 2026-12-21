<?php

declare(strict_types=1);

require_once __DIR__ . '/site-config.php';

/* Shared head, header and footer of the public pages (site.css / site.js). */

function siteE(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

function siteLoggedIn(): bool
{
    return isset($_SESSION['usuario']['id']);
}

function siteHead(string $title, string $description = '', bool $index = true, array $extraCss = []): void
{
    ?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= siteE($title) ?></title>
<?php if ($description !== ''): ?><meta name="description" content="<?= siteE($description) ?>"><?php endif; ?>
<?php if (!$index): ?><meta name="robots" content="noindex"><?php endif; ?>
<meta name="theme-color" content="#f6f5f2">
<link rel="icon" href="img/Logo.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script>
(function (d) {
  var t; try { t = localStorage.getItem('ms-tema'); } catch (e) {}
  if (!t) t = matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
  d.dataset.theme = t;
  // motion.js reveals the first screen; without it (slow, blocked or reduced motion) nothing stays hidden
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    d.classList.add('motion');
    setTimeout(function () { if (!window.__msMotionReady) d.classList.remove('motion'); }, 2500);
  }
})(document.documentElement);
</script>
<link rel="stylesheet" href="css/site.css?v=8">
<?php foreach ($extraCss as $css): ?><link rel="stylesheet" href="<?= siteE($css) ?>">
<?php endforeach; ?>
</head>
<body>
<?php
}

function siteHeader(string $current = ''): void
{
    $logged = siteLoggedIn();
    $links = ['index.php#servicos' => ['Serviços', 'servicos'], 'produtos.php' => ['Loja', 'loja'], 'barbercoins.php' => ['BarberCoins', 'coins'], 'index.php#contato' => ['Contato', 'contato']];
    ?>
<header class="top">
  <div class="wrap top__inner">
    <a class="brand" href="index.php" aria-label="MS Barbearia, início"><span class="brand__mark"><img src="img/Logo.png" alt="" width="500" height="500"></span><span>MS Barbearia</span></a>
    <nav class="nav" id="menu" aria-label="Principal">
      <?php foreach ($links as $href => [$label, $key]): ?>
        <a href="<?= siteE($href) ?>"<?= $current === $key ? ' aria-current="page"' : '' ?>><?= siteE($label) ?></a>
      <?php endforeach; ?>
      <?php if ($logged): ?><a href="agendamento.php"<?= $current === 'agenda' ? ' aria-current="page"' : '' ?>>Minha agenda</a><?php else: ?><a href="login.php"<?= $current === 'entrar' ? ' aria-current="page"' : '' ?>>Entrar</a><?php endif; ?>
      <?php if ($logged): ?><form class="nav__logout" action="logout.php" method="POST"><?= siteCsrfField() ?><button type="submit"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i> Sair da conta</button></form><?php endif; ?>
    </nav>
    <div class="top__actions">
      <button class="icon-btn" type="button" data-theme-toggle aria-label="Trocar tema claro ou escuro">
        <i class="fa-regular fa-moon theme-light-icon" aria-hidden="true"></i><i class="fa-regular fa-sun theme-dark-icon" aria-hidden="true"></i>
      </button>
      <?php if ($logged): ?>
      <form class="top__logout" action="logout.php" method="POST"><?= siteCsrfField() ?><button class="btn btn--small" type="submit" title="Sair da conta" aria-label="Sair da conta"><i class="fa-solid fa-arrow-right-from-bracket" aria-hidden="true"></i><span>Sair</span></button></form>
      <?php endif; ?>
      <a class="btn btn--red btn--small" href="<?= $logged ? 'agendamento.php' : 'login.php' ?>">Agendar</a>
      <button class="icon-btn menu-btn" type="button" data-menu-toggle aria-controls="menu" aria-expanded="false" aria-label="Abrir menu"><i class="fa-solid fa-bars" aria-hidden="true"></i></button>
    </div>
  </div>
</header>
<?php if (isset($_GET['saiu']) && !$logged): ?>
<div class="wrap"><p class="alert alert--ok site-flash" role="status">Você saiu da conta.</p></div>
<?php endif; ?>
<?php
}

/* The logout forms post with the page's CSRF token; every public page loads security.php first. */
function siteCsrfField(): string
{
    return function_exists('csrfField') ? csrfField() : '';
}

function siteFooter(): void
{
    ?>
<footer class="foot">
  <div class="wrap foot__inner">
    <span>MS Barbearia · <?= siteE(msEnderecoLinha()) ?></span>
    <span><a href="produtos.php">Loja</a> · <a href="admin/login.php">Área da barbearia</a></span>
  </div>
</footer>
<script src="js/vendor/gsap.min.js?v=3.15.1" defer></script>
<script src="js/vendor/ScrollTrigger.min.js?v=3.15.1" defer></script>
<script src="js/vendor/SplitText.min.js?v=3.15.1" defer></script>
<script src="js/motion.js?v=1" defer></script>
<script src="js/site.js?v=5" defer></script>
</body>
</html>
<?php
}
