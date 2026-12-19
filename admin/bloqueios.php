<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/blocks.php';
requireAdmin();
$pdo = getDBConnection();
$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = (new DateTimeImmutable('today', $tz))->format('Y-m-d');

$bloqueios = $pdo->prepare('SELECT * FROM ms_bloqueios WHERE data >= ? ORDER BY data, hora_inicio, id');
$bloqueios->execute([$hoje]);
$bloqueios = $bloqueios->fetchAll();

// Clients already booked inside each block, so the barber can warn them.
$conflitos = $pdo->prepare("SELECT a.id, DATE_FORMAT(a.data_agendamento, '%H:%i') hora, a.servico, a.status, u.nome, u.telefone
    FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id
    WHERE DATE(a.data_agendamento) = ? AND HOUR(a.data_agendamento) >= ? AND HOUR(a.data_agendamento) < ? AND a.status <> 'cancelado'
    ORDER BY a.data_agendamento");

$dias = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
$fmtData = function (string $d) use ($dias, $tz): string {
    $dt = new DateTimeImmutable($d, $tz);
    return $dias[(int) $dt->format('w')] . ', ' . $dt->format('d/m/Y');
};
$totalConflitos = 0;
foreach ($bloqueios as &$b) {
    $conflitos->execute([$b['data'], (int) $b['hora_inicio'], (int) $b['hora_fim']]);
    $b['clientes'] = $conflitos->fetchAll();
    $totalConflitos += count($b['clientes']);
}
unset($b);
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Bloquear horários | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=4"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('bloqueios'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Agenda</span><h1>Bloquear horários</h1><p class="muted">Feche um dia inteiro ou só alguns horários. Os clientes não conseguem marcar nesses horários.</p></div></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Novo bloqueio</span><h2 class="section-title">FECHAR HORÁRIOS</h2></div><p>Exemplo: na sexta não dá para atender depois das 18h. Escolha a data, marque "A partir de 18:00" e "Até o fechamento".</p></div>
  <form method="POST" action="bloqueio_action.php" class="admin-product-form" data-block-form>
    <?= csrfField() ?><input type="hidden" name="acao" value="criar">
    <div class="field-ms"><label for="b_data">Data *</label><input id="b_data" class="control-ms" type="date" name="data" min="<?= $hoje ?>" required></div>
    <div class="field-ms"><label class="check-ms"><input type="checkbox" name="dia_todo" value="1" data-day-all> Fechar o dia todo</label></div>
    <div class="field-ms"><label for="b_ini">A partir de</label><select id="b_ini" class="control-ms" name="hora_inicio" data-hour>
      <?php for ($h = MS_ABRE; $h < MS_FECHA; $h++): ?><option value="<?= $h ?>" <?= $h === 18 ? 'selected' : '' ?>><?= sprintf('%02d:00', $h) ?></option><?php endfor; ?>
    </select></div>
    <div class="field-ms"><label for="b_fim">Até</label><select id="b_fim" class="control-ms" name="hora_fim" data-hour>
      <?php for ($h = MS_ABRE + 1; $h <= MS_FECHA; $h++): ?><option value="<?= $h ?>" <?= $h === MS_FECHA ? 'selected' : '' ?>><?= $h === MS_FECHA ? 'o fechamento' : sprintf('%02d:00', $h) ?></option><?php endfor; ?>
    </select></div>
    <div class="field-ms form-wide"><label for="b_motivo">Motivo <span class="muted">(só aparece aqui no painel)</span></label><input id="b_motivo" class="control-ms" name="motivo" maxlength="120" placeholder="Opcional. Ex.: compromisso de família"></div>
    <p class="muted form-wide" data-block-preview aria-live="polite"></p>
    <button class="btn-ms primary form-wide" type="submit"><i class="fa-solid fa-lock"></i> Bloquear horários</button>
  </form>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Agenda fechada</span><h2 class="section-title">PRÓXIMOS BLOQUEIOS</h2></div><p><?= $totalConflitos ? 'Atenção: há clientes que marcaram antes do bloqueio. Eles continuam agendados; avise ou cancele na agenda.' : 'Bloqueios de hoje em diante. Os que já passaram somem daqui.' ?></p></div>
  <?php if (!$bloqueios): ?>
    <p class="muted">Nenhum horário bloqueado. A agenda está aberta das 9h às 18h todos os dias.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Data</th><th>Horários fechados</th><th>Motivo</th><th>Clientes já marcados</th><th>Ações</th></tr></thead>
    <tbody>
    <?php foreach ($bloqueios as $b): $ini = (int) $b['hora_inicio']; $fim = (int) $b['hora_fim']; ?>
      <tr>
        <td><strong><?= msEscape($fmtData($b['data'])) ?></strong></td>
        <td><?= msEscape(msBlockLabel($ini, $fim)) ?><br><span class="muted"><?= $fim - $ini === 1 ? 'Só o horário das ' . sprintf('%02d:00', $ini) : 'Horários das ' . sprintf('%02d:00', $ini) . ' às ' . sprintf('%02d:00', $fim - 1) ?></span></td>
        <td><?= $b['motivo'] !== '' ? msEscape($b['motivo']) : '<span class="muted">—</span>' ?></td>
        <td>
          <?php if (!$b['clientes']): ?><span class="muted">Nenhum</span>
          <?php else: foreach ($b['clientes'] as $c): ?>
            <div class="block-client"><span class="status pendente"><?= msEscape($c['hora']) ?></span> <?= msEscape($c['nome']) ?> · <?= msEscape($c['servico']) ?><?php if ($c['telefone']): ?> · <a href="https://wa.me/55<?= msEscape(preg_replace('/\D+/', '', (string) $c['telefone'])) ?>" target="_blank" rel="noopener">WhatsApp</a><?php endif; ?></div>
          <?php endforeach; endif; ?>
        </td>
        <td>
          <form method="POST" action="bloqueio_action.php" onsubmit="return confirm('Desbloquear esses horários? Os clientes voltam a poder marcar.')">
            <?= csrfField() ?><input type="hidden" name="acao" value="remover"><input type="hidden" name="id" value="<?= (int) $b['id'] ?>">
            <button class="btn-ms ghost" type="submit"><i class="fa-solid fa-lock-open"></i> Desbloquear</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
</main></div>
<script src="../js/premium.js" defer></script>
<script>
(() => {
  const form = document.querySelector('[data-block-form]');
  const all = form.querySelector('[data-day-all]');
  const ini = form.querySelector('[name=hora_inicio]');
  const fim = form.querySelector('[name=hora_fim]');
  const data = form.querySelector('[name=data]');
  const out = form.querySelector('[data-block-preview]');
  const dias = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
  const pad = (h) => String(h).padStart(2, '0') + ':00';
  function update() {
    ini.disabled = fim.disabled = all.checked;
    const a = all.checked ? <?= MS_ABRE ?> : +ini.value;
    const b = all.checked ? <?= MS_FECHA ?> : +fim.value;
    if (!data.value) { out.textContent = 'Escolha a data.'; return; }
    const d = new Date(data.value + 'T12:00:00');
    const quando = dias[d.getDay()] + ', ' + data.value.split('-').reverse().join('/');
    if (b <= a) { out.textContent = 'O horário final precisa ser depois do inicial.'; return; }
    const lista = [];
    for (let h = a; h < b; h++) lista.push(pad(h));
    out.textContent = 'Vai fechar ' + quando + ': ' + lista.join(', ') + '.';
  }
  [all, ini, fim, data].forEach((el) => el.addEventListener('input', update));
  update();
})();
</script>
</body></html>
