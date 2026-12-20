<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/loyalty.php';
requireAdmin();
$pdo = getDBConnection();

$servicos = $pdo->query('SELECT nome, preco, ativo, bc_ganho, bc_custo FROM servicos ORDER BY ativo DESC, nome ASC')->fetchAll();
$produtos = $pdo->query("SELECT id, nome, categoria, tamanho, preco, estoque, ativo, bc_custo FROM ms_produtos WHERE categoria NOT LIKE '% · DEMO' ORDER BY ativo DESC, nome ASC")->fetchAll();
$resgates = $pdo->query("SELECT r.id, r.nome_snapshot, r.custo, r.status, r.criado_em, u.nome, u.telefone FROM ms_barbercoins_resgates r JOIN usuarios u ON u.id = r.usuario_id ORDER BY (r.status = 'pendente') DESC, r.criado_em DESC LIMIT 60")->fetchAll();
$busca = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$sqlClientes = 'SELECT u.id, u.nome, u.email, u.telefone, COALESCE(SUM(m.quantidade), 0) saldo, COUNT(m.id) movimentos FROM usuarios u LEFT JOIN ms_barbercoins_mov m ON m.usuario_id = u.id';
$params = [];
if ($busca !== '') { $sqlClientes .= ' WHERE u.nome LIKE ? OR u.email LIKE ? OR u.telefone LIKE ?'; $params = ['%' . $busca . '%', '%' . $busca . '%', '%' . $busca . '%']; }
$sqlClientes .= ' GROUP BY u.id, u.nome, u.email, u.telefone ORDER BY saldo DESC, u.nome ASC LIMIT 100';
$st = $pdo->prepare($sqlClientes); $st->execute($params); $clientes = $st->fetchAll();
$extrato = $pdo->query('SELECT m.quantidade, m.descricao, m.origem, m.criado_em, u.nome FROM ms_barbercoins_mov m JOIN usuarios u ON u.id = m.usuario_id ORDER BY m.criado_em DESC, m.id DESC LIMIT 40')->fetchAll();

$circulando = (int) $pdo->query('SELECT COALESCE(SUM(quantidade), 0) FROM ms_barbercoins_mov')->fetchColumn();
$distribuidas = (int) $pdo->query("SELECT COALESCE(SUM(quantidade), 0) FROM ms_barbercoins_mov WHERE quantidade > 0")->fetchColumn();
$pendentes = count(array_filter($resgates, fn($r) => $r['status'] === 'pendente'));
$origemLabel = ['atendimento' => 'Serviço feito', 'agendamento' => 'Pagou serviço', 'resgate' => 'Troca de produto', 'ajuste' => 'Ajuste manual'];
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>BarberCoins | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=5"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('coins'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Fidelidade</span><h1>BarberCoins</h1><p class="muted">O cliente ganha moedas quando você marca "Veio" na agenda. Aqui você decide quanto cada serviço rende e quanto custa cada serviço e produto em moedas.</p></div><a class="btn-ms ghost" href="../barbercoins.php" target="_blank" rel="noopener">Ver página do cliente <i class="fa-solid fa-arrow-up-right-from-square"></i></a></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>
<section class="admin-mini-stats">
  <div class="stat-card"><span>Moedas com os clientes</span><strong><?= number_format($circulando, 0, ',', '.') ?></strong></div>
  <div class="stat-card"><span>Moedas já distribuídas</span><strong><?= number_format($distribuidas, 0, ',', '.') ?></strong></div>
  <div class="stat-card"><span>Trocas para entregar</span><strong><?= $pendentes ?></strong></div>
</section>

<?php if ($pendentes > 0 || $resgates): ?>
<section class="panel-ms" id="trocas">
  <div class="section-head"><div><span class="eyebrow">Trocas</span><h2 class="section-title">PRODUTOS TROCADOS</h2></div><p>O estoque já foi separado na hora da troca. Cancelar devolve as moedas ao cliente e a peça ao estoque.</p></div>
  <?php if (!$resgates): ?><p class="muted">Nenhuma troca ainda.</p><?php else: ?>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Troca</th><th>Cliente</th><th>Produto</th><th>Moedas</th><th>Situação</th><th>Ações</th></tr></thead>
    <tbody><?php foreach ($resgates as $r): ?>
      <tr>
        <td>#<?= (int) $r['id'] ?><div class="muted"><?= msEscape(date('d/m/Y H:i', strtotime((string) $r['criado_em']))) ?></div></td>
        <td><strong><?= msEscape($r['nome']) ?></strong><div class="muted"><?= msEscape((string) $r['telefone']) ?></div></td>
        <td><?= msEscape($r['nome_snapshot']) ?></td>
        <td><?= (int) $r['custo'] ?> BC</td>
        <td><span class="status <?= $r['status'] === 'entregue' ? 'confirmado' : ($r['status'] === 'cancelado' ? 'cancelado' : 'pendente') ?>"><?= $r['status'] === 'pendente' ? 'Para entregar' : msEscape(ucfirst((string) $r['status'])) ?></span></td>
        <td><?php if ($r['status'] === 'pendente'): ?><div class="row-actions">
          <form method="POST" action="barbercoins_action.php"><?= csrfField() ?><input type="hidden" name="acao" value="entregar"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn-ms success"><i class="fa-solid fa-check"></i> Entregue</button></form>
          <form method="POST" action="barbercoins_action.php" onsubmit="return confirm('Cancelar a troca? As moedas voltam ao cliente.')"><?= csrfField() ?><input type="hidden" name="acao" value="cancelar_resgate"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn-ms danger">Cancelar</button></form>
        </div><?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="panel-ms" id="servicos">
  <div class="section-head"><div><span class="eyebrow">Serviços</span><h2 class="section-title">QUANTO RENDE E QUANTO CUSTA</h2></div><p><strong>Rende</strong>: moedas que o cliente ganha ao fazer o serviço. <strong>Custa</strong>: moedas para pagar o serviço inteiro. Deixe "custa" vazio para o serviço não poder ser pago com moedas.</p></div>
  <form method="POST" action="barbercoins_action.php">
    <?= csrfField() ?><input type="hidden" name="acao" value="servicos">
    <div class="table-wrap"><table class="table-ms">
      <thead><tr><th>Serviço</th><th>Preço</th><th>Rende (BC)</th><th>Custa (BC)</th></tr></thead>
      <tbody><?php foreach ($servicos as $i => $s): ?>
        <tr>
          <td><strong><?= msEscape($s['nome']) ?></strong><?php if (!(int) $s['ativo']): ?><div class="muted">Oculto no site</div><?php endif; ?><input type="hidden" name="nome[<?= $i ?>]" value="<?= msEscape($s['nome']) ?>"></td>
          <td><?= msMoney((float) $s['preco']) ?></td>
          <td><input class="control-ms coin-input" type="number" name="ganho[<?= $i ?>]" min="0" max="100000" value="<?= (int) $s['bc_ganho'] ?>" aria-label="Moedas que <?= msEscape($s['nome']) ?> rende"></td>
          <td><input class="control-ms coin-input" type="number" name="custo[<?= $i ?>]" min="1" max="1000000" value="<?= $s['bc_custo'] !== null ? (int) $s['bc_custo'] : '' ?>" placeholder="Não troca" aria-label="Moedas para pagar <?= msEscape($s['nome']) ?>"></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <button class="btn-ms primary" type="submit" style="margin-top:14px"><i class="fa-solid fa-floppy-disk"></i> Salvar serviços</button>
  </form>
</section>

<section class="panel-ms" id="produtos">
  <div class="section-head"><div><span class="eyebrow">Loja</span><h2 class="section-title">PRODUTOS POR MOEDAS</h2></div><p>Quantas moedas custa cada produto. Deixe vazio para o produto não aparecer na troca. As peças de exemplo (conceito) não entram aqui.</p></div>
  <?php if (!$produtos): ?>
    <p class="muted">Nenhum produto real cadastrado. Cadastre em <a href="produtos.php">Produtos e estoque</a> e volte aqui para dar o preço em moedas.</p>
  <?php else: ?>
  <form method="POST" action="barbercoins_action.php">
    <?= csrfField() ?><input type="hidden" name="acao" value="produtos">
    <div class="table-wrap"><table class="table-ms">
      <thead><tr><th>Produto</th><th>Preço</th><th>Estoque</th><th>Custa (BC)</th></tr></thead>
      <tbody><?php foreach ($produtos as $i => $p): ?>
        <tr>
          <td><strong><?= msEscape($p['nome']) ?></strong><div class="muted"><?= msEscape($p['categoria']) ?> · <?= msEscape($p['tamanho']) ?><?= (int) $p['ativo'] ? '' : ' · oculto' ?></div><input type="hidden" name="id[<?= $i ?>]" value="<?= (int) $p['id'] ?>"></td>
          <td><?= msMoney((float) $p['preco']) ?></td>
          <td><?= (int) $p['estoque'] ?></td>
          <td><input class="control-ms coin-input" type="number" name="custo[<?= $i ?>]" min="1" max="1000000" value="<?= $p['bc_custo'] !== null ? (int) $p['bc_custo'] : '' ?>" placeholder="Não troca" aria-label="Moedas para trocar por <?= msEscape($p['nome']) ?>"></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <button class="btn-ms primary" type="submit" style="margin-top:14px"><i class="fa-solid fa-floppy-disk"></i> Salvar produtos</button>
  </form>
  <?php endif; ?>
</section>

<section class="panel-ms" id="clientes">
  <div class="section-head"><div><span class="eyebrow">Clientes</span><h2 class="section-title">SALDOS</h2></div><p>Use o ajuste para dar um bônus (número positivo) ou corrigir um saldo (número negativo). Tudo fica no extrato do cliente.</p></div>
  <form class="admin-filters" method="GET" action="barbercoins.php#clientes"><input class="control-ms" type="search" name="q" maxlength="80" placeholder="Buscar por nome, e-mail ou telefone" value="<?= msEscape($busca) ?>"><button class="btn-ms ghost">Buscar</button></form>
  <?php if (!$clientes): ?><p class="muted">Nenhum cliente encontrado.</p><?php else: ?>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Cliente</th><th>Saldo</th><th>Ajustar</th></tr></thead>
    <tbody><?php foreach ($clientes as $c): ?>
      <tr>
        <td><strong><?= msEscape($c['nome']) ?></strong><div class="muted"><?= msEscape($c['email']) ?><?= $c['telefone'] ? ' · ' . msEscape($c['telefone']) : '' ?></div></td>
        <td><strong><?= number_format((int) $c['saldo'], 0, ',', '.') ?> BC</strong></td>
        <td>
          <form method="POST" action="barbercoins_action.php" class="adjust-form">
            <?= csrfField() ?><input type="hidden" name="acao" value="ajustar"><input type="hidden" name="usuario_id" value="<?= (int) $c['id'] ?>">
            <input class="control-ms coin-input" type="number" name="quantidade" min="-100000" max="100000" required placeholder="+10 ou -5" aria-label="Moedas para <?= msEscape($c['nome']) ?>">
            <input class="control-ms" name="motivo" maxlength="120" required placeholder="Motivo (ex.: aniversário)" aria-label="Motivo do ajuste">
            <button class="btn-ms ghost" type="submit">Aplicar</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Histórico</span><h2 class="section-title">ÚLTIMAS MOVIMENTAÇÕES</h2></div><p>As 40 mais recentes, de todos os clientes.</p></div>
  <?php if (!$extrato): ?><p class="muted">Nenhuma movimentação ainda. As primeiras moedas entram quando você marcar "Veio" num atendimento.</p><?php else: ?>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Quando</th><th>Cliente</th><th>O quê</th><th>Moedas</th></tr></thead>
    <tbody><?php foreach ($extrato as $m): $q = (int) $m['quantidade']; ?>
      <tr>
        <td><?= msEscape(date('d/m/Y H:i', strtotime((string) $m['criado_em']))) ?></td>
        <td><?= msEscape($m['nome']) ?></td>
        <td><?= msEscape($m['descricao']) ?><div class="muted"><?= msEscape($origemLabel[$m['origem']] ?? $m['origem']) ?></div></td>
        <td><strong class="<?= $q >= 0 ? 'coin-plus' : 'coin-minus' ?>"><?= $q >= 0 ? '+' : '−' ?><?= abs($q) ?></strong></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
</main></div><script src="../js/premium.js" defer></script></body></html>
