<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/blocks.php';
requireAdmin();
$pdo = getDBConnection();
$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = new DateTimeImmutable('today', $tz);
$agora = new DateTimeImmutable('now', $tz);

$quando = (string) ($_GET['quando'] ?? 'amanha');
$faixas = [
    'hoje' => ['Hoje', 0, 1],
    'amanha' => ['Amanhã', 1, 2],
    'semana' => ['Próximos 7 dias', 0, 7],
];
if (!isset($faixas[$quando])) { $quando = 'amanha'; }
[, $de, $ate] = $faixas[$quando];

$st = $pdo->prepare("SELECT a.id, a.servico, a.data_agendamento, a.status, a.lembrete_em, u.nome, u.telefone
    FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id
    WHERE a.data_agendamento >= ? AND a.data_agendamento < ? AND a.status <> 'cancelado'
    ORDER BY a.data_agendamento");
$st->execute([$hoje->modify("+{$de} day")->format('Y-m-d 00:00:00'), $hoje->modify("+{$ate} day")->format('Y-m-d 00:00:00')]);
$itens = $st->fetchAll();
$semLembrete = count(array_filter($itens, fn($i) => $i['lembrete_em'] === null && $i['data_agendamento'] > $agora->format('Y-m-d H:i:s')));
$dias = MS_DIAS_SEMANA;
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Lembretes | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=5"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('lembretes'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Agenda</span><h1>Lembretes</h1><p class="muted">Avise os clientes pelo WhatsApp antes do horário. Quem recebe lembrete falta menos.</p></div></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>

<section class="admin-mini-stats">
  <div class="stat-card"><span>Horários <?= msEscape(mb_strtolower($faixas[$quando][0])) ?></span><strong><?= count($itens) ?></strong></div>
  <div class="stat-card"><span>Ainda sem lembrete</span><strong><?= $semLembrete ?></strong></div>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">WhatsApp</span><h2 class="section-title">QUEM AVISAR</h2></div>
    <nav class="tabs-ms" aria-label="Período">
      <?php foreach ($faixas as $chave => [$rotulo]): ?><a class="btn-ms <?= $chave === $quando ? 'primary' : 'ghost' ?>" href="?quando=<?= $chave ?>"><?= msEscape($rotulo) ?></a><?php endforeach; ?>
    </nav>
  </div>
  <?php if (!$itens): ?>
    <p class="muted">Nenhum horário marcado nesse período.</p>
  <?php else: ?>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Quando</th><th>Cliente</th><th>Serviço</th><th>Lembrete</th><th>Ação</th></tr></thead>
    <tbody>
    <?php foreach ($itens as $i):
      $dt = new DateTimeImmutable((string) $i['data_agendamento'], $tz);
      $fone = msTelefoneWhatsapp((string) $i['telefone']);
      $passou = $dt <= $agora;
    ?>
      <tr>
        <td><strong><?= msEscape(msHoraCurta($dt->format('H:i'))) ?></strong><br><span class="muted"><?= msEscape($dias[(int) $dt->format('w')]) ?>, <?= $dt->format('d/m') ?></span></td>
        <td><?= msEscape($i['nome']) ?><br><span class="muted"><?= msEscape((string) $i['telefone']) ?></span></td>
        <td><?= msEscape($i['servico']) ?></td>
        <td>
          <?php if ($i['lembrete_em'] !== null): $l = new DateTimeImmutable((string) $i['lembrete_em'], new DateTimeZone('UTC')); $l = $l->setTimezone($tz); ?>
            <span class="status confirmado">Enviado <?= $l->format('d/m H:i') ?></span>
          <?php else: ?><span class="status pendente">Não enviado</span><?php endif; ?>
        </td>
        <td>
          <?php if ($passou): ?><span class="muted">Já passou</span>
          <?php elseif ($fone === ''): ?><span class="muted">Sem telefone válido</span>
          <?php else: ?>
            <form method="POST" action="lembrete_action.php" target="_blank" rel="noopener">
              <?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $i['id'] ?>">
              <button class="btn-ms <?= $i['lembrete_em'] === null ? 'success' : 'ghost' ?>" type="submit"><i class="fa-brands fa-whatsapp"></i> <?= $i['lembrete_em'] === null ? 'Lembrar' : 'Lembrar de novo' ?></button>
            </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <p class="muted" style="font-size:.8rem;margin:14px 0 0">O botão abre o WhatsApp com a mensagem pronta para você só enviar. Ele marca o lembrete como enviado na hora em que abre; recarregue a página para ver.</p>
  <?php endif; ?>
</section>
</main></div>
<script src="../js/premium.js" defer></script></body></html>
