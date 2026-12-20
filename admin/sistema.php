<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
requireAdmin();

$t0 = microtime(true);
$pdo = getDBConnection();
$pdo->query('SELECT 1');
$latenciaMs = (int) round((microtime(true) - $t0) * 1000);

$versaoBanco = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
$versaoSistema = (int) $pdo->query('SELECT MAX(versao) FROM ms_schema_versao')->fetchColumn();
$contagem = fn(string $sql): int => (int) $pdo->query($sql)->fetchColumn();
$totais = [
    'Clientes' => $contagem('SELECT COUNT(*) FROM usuarios'),
    'Agendamentos (todos)' => $contagem('SELECT COUNT(*) FROM agendamentos'),
    'Pedidos da loja' => $contagem('SELECT COUNT(*) FROM ms_pedidos'),
    'Produtos' => $contagem('SELECT COUNT(*) FROM ms_produtos'),
];

// The keep-awake watcher calls health.php every few minutes and leaves a timestamp.
$ping = $pdo->query("SELECT valor FROM ms_config WHERE chave = 'ultimo_ping'")->fetchColumn();
$minutosPing = null;
if ($ping) {
    $minutosPing = max(0, (int) floor((time() - (new DateTimeImmutable((string) $ping, new DateTimeZone('UTC')))->getTimestamp()) / 60));
}
$acordado = $minutosPing !== null && $minutosPing <= 20;
$backups = [
    'clientes' => ['Clientes', 'Nome, e-mail, telefone e data de cadastro (sem senhas).', 'fa-users'],
    'agendamentos' => ['Agendamentos', 'Todos os horários: data, cliente, serviço, valor e situação.', 'fa-calendar-days'],
    'pedidos' => ['Pedidos da loja', 'Cliente, telefone, total, desconto e situação de cada pedido.', 'fa-bag-shopping'],
];
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Sistema | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=5"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('sistema'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Sistema</span><h1>Sistema</h1><p class="muted">Saúde do site, cópia dos seus dados e como manter tudo rápido.</p></div></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>

<section class="admin-mini-stats">
  <div class="stat-card"><span>Banco de dados</span><strong class="ok"><i class="fa-solid fa-circle-check"></i> Conectado</strong></div>
  <div class="stat-card"><span>Resposta do banco</span><strong><?= $latenciaMs ?> ms</strong></div>
  <div class="stat-card"><span>Site acordado</span><strong class="<?= $acordado ? 'ok' : 'warn' ?>"><?= $acordado ? 'Sim' : 'Sem aviso recente' ?></strong></div>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Velocidade</span><h2 class="section-title">SITE ACORDADO</h2></div><p>O plano gratuito do Render "dorme" depois de 15 minutos sem visitas, e a primeira pessoa espera uns 40 segundos. Um vigia gratuito que visita o site a cada poucos minutos evita isso.</p></div>
  <?php if ($acordado): ?>
    <p><span class="status confirmado">Funcionando</span> O vigia visitou o site há <?= $minutosPing === 0 ? 'menos de 1 minuto' : $minutosPing . ' min' ?>.</p>
  <?php else: ?>
    <p><span class="status pendente">Atenção</span> <?= $minutosPing === null ? 'Nenhuma visita do vigia foi registrada ainda.' : 'A última visita do vigia foi há ' . $minutosPing . ' min.' ?> Se acabou de publicar, aguarde alguns minutos e recarregue.</p>
  <?php endif; ?>
  <ul class="sys-list">
    <li>O repositório já tem um vigia do GitHub (<code>.github/workflows/keep-alive.yml</code>) que visita <code>/health.php</code> a cada 5 minutos, de graça.</li>
    <li>Se preferir um serviço próprio, o UptimeRobot (gratuito) faz o mesmo: crie um monitor HTTP para <code>https://ms-barbearia.onrender.com/health.php</code> a cada 5 minutos.</li>
    <li>O jeito mais seguro para um negócio é o plano pago mais barato do Render, que nunca dorme.</li>
  </ul>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Segurança dos dados</span><h2 class="section-title">BACKUP</h2></div><p>Baixe uma cópia em planilha (abre no Excel ou no Google Planilhas). Vale fazer uma vez por mês e guardar num lugar seguro.</p></div>
  <div class="backup-grid">
    <?php foreach ($backups as $tipo => [$titulo, $desc, $icone]): ?>
      <form method="POST" action="backup.php" class="backup-card">
        <?= csrfField() ?><input type="hidden" name="tipo" value="<?= $tipo ?>">
        <i class="fa-solid <?= $icone ?>" aria-hidden="true"></i>
        <strong><?= msEscape($titulo) ?></strong>
        <span class="muted"><?= msEscape($desc) ?></span>
        <button class="btn-ms ghost" type="submit"><i class="fa-solid fa-download"></i> Baixar planilha</button>
      </form>
    <?php endforeach; ?>
  </div>
  <p class="muted" style="font-size:.8rem;margin:14px 0 0">As planilhas têm dados pessoais dos clientes. Guarde com cuidado e não envie para quem não precisa.</p>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Números</span><h2 class="section-title">O QUE ESTÁ GUARDADO</h2></div></div>
  <div class="table-wrap"><table class="table-ms"><tbody>
    <?php foreach ($totais as $rotulo => $n): ?><tr><td><?= msEscape($rotulo) ?></td><td><strong><?= $n ?></strong></td></tr><?php endforeach; ?>
    <tr><td>Versão do sistema</td><td><?= $versaoSistema ?></td></tr>
    <tr><td>Banco de dados</td><td><?= msEscape($versaoBanco) ?></td></tr>
  </tbody></table></div>
</section>
</main></div>
<script src="../js/premium.js" defer></script></body></html>
