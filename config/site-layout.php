<?php

declare(strict_types=1);

require_once __DIR__ . '/site-config.php';
require_once __DIR__ . '/mailer.php';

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
<?php siteShareTags($title, $description); ?>
<link rel="icon" href="img/Logo.ico">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Serif+Display&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<script>
(function (d) {
  var t; try { t = localStorage.getItem('ms-tema'); } catch (e) {}
  // Light first; dark only for whoever picked it with the theme button.
  if (t !== 'dark') t = 'light';
  d.dataset.theme = t;
  // motion.js reveals the first screen; without it (slow, blocked or reduced motion) nothing stays hidden
  if (!matchMedia('(prefers-reduced-motion: reduce)').matches) {
    d.classList.add('motion');
    setTimeout(function () { if (!window.__msMotionReady) d.classList.remove('motion'); }, 2500);
  }
})(document.documentElement);
</script>
<link rel="stylesheet" href="css/site.css?v=10">
<?php foreach ($extraCss as $css): ?><link rel="stylesheet" href="<?= siteE($css) ?>">
<?php endforeach; ?>
</head>
<body>
<?php
}

/** Preview when the link is shared (WhatsApp, Instagram, Facebook) and, on the home page, the shop's data for Google. */
function siteShareTags(string $title, string $description): void
{
    $base = msSiteUrl();
    $path = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $url = $base . ($path !== '' ? $path : '/');
    $image = $base . '/img/og-ms-barbearia.jpg';
    if ($description === '') {
        $description = 'Corte e barba com hora marcada em ' . msCidadeUf() . '. Agende pelo site.';
    }
    ?>
<meta property="og:type" content="website">
<meta property="og:locale" content="pt_BR">
<meta property="og:site_name" content="MS Barbearia">
<meta property="og:title" content="<?= siteE($title) ?>">
<meta property="og:description" content="<?= siteE($description) ?>">
<meta property="og:url" content="<?= siteE($url) ?>">
<meta property="og:image" content="<?= siteE($image) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="Barbeiro cortando o cabelo de um cliente na MS Barbearia">
<meta name="twitter:card" content="summary_large_image">
<?php
    $script = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    if ($script !== 'index.php' && $script !== '') {
        return;
    }
    $c = msConfig();
    $dias = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $abertos = array_map(fn (int $d): string => $dias[$d], msDiasAbertos());
    $dados = [
        '@context' => 'https://schema.org',
        '@type' => 'HairSalon',
        'name' => 'MS Barbearia',
        'url' => $base . '/',
        'image' => $image,
        'logo' => $base . '/img/Logo.png',
        'telephone' => '+' . msWhatsappDigitos(),
        'priceRange' => 'R$',
        'address' => array_filter([
            '@type' => 'PostalAddress',
            'streetAddress' => $c['endereco'],
            'addressLocality' => $c['cidade'],
            'addressRegion' => $c['uf'],
            'postalCode' => $c['cep'],
            'addressCountry' => 'BR',
        ], fn ($v) => $v !== ''),
    ];
    if ($abertos) {
        $dados['openingHoursSpecification'] = [[
            '@type' => 'OpeningHoursSpecification',
            'dayOfWeek' => $abertos,
            'opens' => sprintf('%02d:00', msAbre()),
            'closes' => msFecha() >= 24 ? '23:59' : sprintf('%02d:00', msFecha()),
        ]];
    }
    ?>
<script type="application/ld+json"><?= json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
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
<?php if (msWhatsappDigitos() !== ''): ?>
<a class="wa-fab" href="<?= siteE(msWhatsappLink('Oi! Vim pelo site da MS Barbearia.')) ?>" target="_blank" rel="noopener" aria-label="Conversar com a barbearia no WhatsApp">
  <i class="fa-brands fa-whatsapp" aria-hidden="true"></i>
</a>
<?php endif; ?>
<script src="js/vendor/gsap.min.js?v=3.15.1" defer></script>
<script src="js/vendor/ScrollTrigger.min.js?v=3.15.1" defer></script>
<script src="js/vendor/SplitText.min.js?v=3.15.1" defer></script>
<script src="js/motion.js?v=2" defer></script>
<script src="js/site.js?v=6" defer></script>
</body>
</html>
<?php
}
