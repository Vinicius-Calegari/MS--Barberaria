<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/site-config.php';
requireAdmin();
$pdo = getDBConnection();
$cfg = msConfig();
$trocadas = msFotosTrocadas();

// Photo slots: the fixed ones, then one per service (hidden services too).
$servicosSite = require __DIR__ . '/../config/services.php';
$slots = [];
foreach (MS_FOTOS_FIXAS as $chave => [$label, $arquivo, $alt]) {
    $slots[] = ['chave' => $chave, 'label' => $label, 'original' => $arquivo, 'alt_original' => $alt, 'grupo' => 'Páginas', 'com_alt' => true];
}
foreach ($pdo->query('SELECT nome, ativo FROM servicos ORDER BY nome') as $s) {
    $nome = (string) $s['nome'];
    $original = $servicosSite[$nome]['imagem_original'] ?? 'img/Corte.jpg';
    $slots[] = ['chave' => 'servico:' . $nome, 'label' => $nome . ((int) $s['ativo'] ? '' : ' (oculto)'), 'original' => $original, 'alt_original' => '', 'grupo' => 'Serviços', 'com_alt' => false];
}
$grupos = [];
foreach ($slots as $slot) { $grupos[$slot['grupo']][] = $slot; }
$descricaoGrupo = [
    'Páginas' => 'As 3 fotos do topo da página inicial e as fotos das telas de entrar e criar conta.',
    'Serviços' => 'A foto pequena que aparece ao lado de cada serviço na lista de preços.',
];
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Fotos e endereço | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=5"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('site'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Site</span><h1>Fotos e endereço</h1><p class="muted">O que você salvar aqui aparece no site na hora.</p></div><a class="btn-ms ghost" href="../index.php" target="_blank" rel="noopener">Ver site <i class="fa-solid fa-arrow-up-right-from-square"></i></a></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>

<section class="panel-ms" id="endereco">
  <div class="section-head"><div><span class="eyebrow">Onde fica</span><h2 class="section-title">ENDEREÇO</h2></div><p>Aparece no topo da página inicial, em "Como chegar", no rodapé e no mapa. A cidade também entra no título do site que aparece no Google.</p></div>
  <form method="POST" action="site_action.php" class="admin-product-form">
    <?= csrfField() ?><input type="hidden" name="acao" value="endereco">
    <div class="field-ms form-wide"><label for="s_endereco">Rua e número *</label><input id="s_endereco" class="control-ms" name="endereco" maxlength="120" required value="<?= msEscape($cfg['endereco']) ?>" placeholder="Ex.: R. Prof. Otaviano de Brito, 27"></div>
    <div class="field-ms"><label for="s_bairro">Bairro</label><input id="s_bairro" class="control-ms" name="bairro" maxlength="80" value="<?= msEscape($cfg['bairro']) ?>" placeholder="Opcional"></div>
    <div class="field-ms"><label for="s_cidade">Cidade *</label><input id="s_cidade" class="control-ms" name="cidade" maxlength="80" required value="<?= msEscape($cfg['cidade']) ?>"></div>
    <div class="field-ms"><label for="s_uf">Estado *</label><select id="s_uf" class="control-ms" name="uf"><?php foreach (MS_UFS as $sigla => $nomeUf): ?><option value="<?= $sigla ?>" <?= $cfg['uf'] === $sigla ? 'selected' : '' ?>><?= msEscape($nomeUf) ?> (<?= $sigla ?>)</option><?php endforeach; ?></select></div>
    <div class="field-ms"><label for="s_cep">CEP</label><input id="s_cep" class="control-ms" name="cep" maxlength="9" inputmode="numeric" pattern="\d{5}-?\d{3}" value="<?= msEscape($cfg['cep']) ?>" placeholder="Opcional, ajuda o mapa"></div>
    <button class="btn-ms primary form-wide" type="submit"><i class="fa-solid fa-floppy-disk"></i> Salvar endereço</button>
  </form>
  <div class="map-preview">
    <div><strong>Como está no site:</strong> <?= msEscape(msEnderecoLinha()) ?><br><a class="muted" href="<?= msEscape(msMapaLink()) ?>" target="_blank" rel="noopener">Conferir no Google Maps <i class="fa-solid fa-arrow-up-right-from-square"></i></a></div>
    <iframe title="Mapa do endereço salvo" src="<?= msEscape(msMapaEmbed()) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
  </div>
</section>

<?php foreach ($grupos as $grupo => $itens): ?>
<section class="panel-ms" id="fotos-<?= $grupo === 'Serviços' ? 'servicos' : 'paginas' ?>">
  <div class="section-head"><div><span class="eyebrow">Fotos</span><h2 class="section-title"><?= msEscape(mb_strtoupper($grupo)) ?></h2></div><p><?= msEscape($descricaoGrupo[$grupo]) ?> Fotos do celular são reduzidas automaticamente antes de enviar.</p></div>
  <div class="photo-grid">
    <?php foreach ($itens as $slot):
      $trocada = isset($trocadas[$slot['chave']]);
      $url = '../' . msFotoUrl($slot['chave'], $slot['original']);
      $alt = msFotoAlt($slot['chave'], $slot['alt_original']);
    ?>
    <article class="photo-card">
      <div class="photo-card__img"><img src="<?= msEscape($url) ?>" alt="" loading="lazy" data-preview></div>
      <div class="photo-card__body">
        <strong><?= msEscape($slot['label']) ?></strong>
        <span class="status <?= $trocada ? 'confirmado' : 'pendente' ?>"><?= $trocada ? 'Foto sua' : 'Foto original' ?></span>
        <form method="POST" action="site_action.php" enctype="multipart/form-data" class="photo-form" data-photo-form>
          <?= csrfField() ?><input type="hidden" name="acao" value="foto"><input type="hidden" name="chave" value="<?= msEscape($slot['chave']) ?>">
          <label class="btn-ms ghost photo-pick"><i class="fa-solid fa-image"></i> Escolher foto<input type="file" name="foto" accept="image/jpeg,image/png,image/webp" required hidden></label>
          <?php if ($slot['com_alt']): ?>
            <label class="photo-alt">Descrição da foto <span class="muted">(para quem usa leitor de tela)</span><input class="control-ms" name="alt" maxlength="160" value="<?= msEscape($alt) ?>"></label>
          <?php endif; ?>
          <p class="photo-msg muted" data-photo-msg aria-live="polite"></p>
          <button class="btn-ms primary" type="submit" disabled><i class="fa-solid fa-upload"></i> Salvar foto</button>
        </form>
        <?php if ($trocada): ?>
          <form method="POST" action="site_action.php" onsubmit="return confirm('Voltar para a foto original?')">
            <?= csrfField() ?><input type="hidden" name="acao" value="restaurar"><input type="hidden" name="chave" value="<?= msEscape($slot['chave']) ?>">
            <button class="btn-ms ghost photo-reset" type="submit">Voltar à original</button>
          </form>
        <?php endif; ?>
      </div>
    </article>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
</main></div>
<script src="../js/premium.js" defer></script><script src="../js/admin-fotos.js?v=1" defer></script></body></html>
