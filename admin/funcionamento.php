<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/blocks.php';
requireAdmin();
$pdo = getDBConnection();
$cfg = msConfig();
$abertos = msDiasAbertos();
$servicos = $pdo->query('SELECT nome, duracao, ativo FROM servicos ORDER BY nome')->fetchAll();
// Phone as typed by a person: without the country code.
$zap = msWhatsappDigitos();
if (str_starts_with($zap, '55')) { $zap = substr($zap, 2); }
$ordem = [1, 2, 3, 4, 5, 6, 0]; // week starts on Monday here
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Funcionamento | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=5"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('funcionamento'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Agenda</span><h1>Funcionamento</h1><p class="muted">Dias e horários em que a barbearia atende, e o WhatsApp do site.</p></div></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Agenda</span><h2 class="section-title">DIAS E HORÁRIOS</h2></div><p>Hoje o site mostra: <strong><?= msEscape(ucfirst(msDiasTexto())) ?>, <?= msEscape(msHorarioTexto()) ?></strong>. Dias fechados não aparecem para agendar, e a página inicial usa esse mesmo texto.</p></div>
  <form method="POST" action="funcionamento_action.php" class="admin-product-form">
    <?= csrfField() ?>
    <div class="field-ms form-wide"><label>Dias em que atende</label>
      <div class="days-pick">
        <?php foreach ($ordem as $d): ?>
          <label class="day-chip"><input type="checkbox" name="dias[]" value="<?= $d ?>" <?= in_array($d, $abertos, true) ? 'checked' : '' ?>><span><?= msEscape(ucfirst(mb_substr(MS_DIAS_SEMANA[$d], 0, 3))) ?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="field-ms"><label for="f_abre">Abre às</label><select id="f_abre" class="control-ms" name="hora_abre">
      <?php for ($h = 0; $h <= 22; $h++): ?><option value="<?= $h ?>" <?= $h === msAbre() ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?>
    </select></div>
    <div class="field-ms"><label for="f_fecha">Fecha às</label><select id="f_fecha" class="control-ms" name="hora_fecha">
      <?php for ($h = 1; $h <= 24; $h++): ?><option value="<?= $h ?>" <?= $h === msFecha() ? 'selected' : '' ?>><?= sprintf('%02d:00', $h % 24) . ($h === 24 ? ' (meia-noite)' : '') ?></option><?php endfor; ?>
    </select></div>
    <div class="field-ms"><label for="f_passo">Horários a cada</label><select id="f_passo" class="control-ms" name="passo">
      <option value="30" <?= msPasso() === 30 ? 'selected' : '' ?>>30 minutos (9:00, 9:30, 10:00…)</option>
      <option value="60" <?= msPasso() === 60 ? 'selected' : '' ?>>1 hora (9:00, 10:00…)</option>
    </select></div>
    <div class="field-ms"><label for="f_zap">WhatsApp do site</label><input id="f_zap" class="control-ms" name="whatsapp" inputmode="tel" maxlength="16" required value="<?= msEscape($zap) ?>" placeholder="DDD + número. Ex.: 31 99526-2066"></div>
    <button class="btn-ms primary form-wide" type="submit"><i class="fa-solid fa-floppy-disk"></i> Salvar funcionamento</button>
  </form>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Tempo de cada serviço</span><h2 class="section-title">DURAÇÃO</h2></div><p>A agenda usa o tempo de cada serviço: um corte de 60 minutos às 9:00 deixa livre a partir das 10:00, e uma barba de 45 minutos libera mais cedo. Para mudar, edite o serviço em <a href="servicos.php">Serviços e preços</a>.</p></div>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Serviço</th><th>Duração</th><th>Situação</th></tr></thead>
    <tbody>
    <?php foreach ($servicos as $s): ?>
      <tr><td><strong><?= msEscape($s['nome']) ?></strong></td><td><?= (int) $s['duracao'] ?> min</td><td><span class="status <?= (int) $s['ativo'] ? 'confirmado' : 'cancelado' ?>"><?= (int) $s['ativo'] ? 'No site' : 'Oculto' ?></span></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
</main></div>
<script src="../js/premium.js" defer></script></body></html>
