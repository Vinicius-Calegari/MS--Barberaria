<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/loyalty.php';
requireAdmin();
$pdo = getDBConnection();
$cupons = $pdo->query("SELECT c.*,
    (SELECT COUNT(*) FROM agendamentos a WHERE a.cupom_id = c.id AND a.status <> 'cancelado') usos_agenda,
    (SELECT COUNT(*) FROM ms_pedidos p WHERE p.cupom_id = c.id AND p.status <> 'cancelado') usos_loja,
    (SELECT COALESCE(SUM(a.desconto), 0) FROM agendamentos a WHERE a.cupom_id = c.id AND a.status <> 'cancelado')
      + (SELECT COALESCE(SUM(p.desconto), 0) FROM ms_pedidos p WHERE p.cupom_id = c.id AND p.status <> 'cancelado') total_desconto
  FROM ms_cupons c ORDER BY c.ativo DESC, c.criado_em DESC, c.id DESC")->fetchAll();
$hoje = (new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
$ativos = count(array_filter($cupons, fn($c) => (int) $c['ativo'] && ($c['valido_ate'] === null || $c['valido_ate'] >= $hoje)));
$usosTotal = array_sum(array_map(fn($c) => (int) $c['usos_agenda'] + (int) $c['usos_loja'], $cupons));
$descontoTotal = array_sum(array_map(fn($c) => (float) $c['total_desconto'], $cupons));
$aplicaLabel = ['tudo' => 'Serviços e loja', 'servicos' => 'Só serviços', 'loja' => 'Só loja'];
?>
<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Cupons | MS Studio</title><link rel="icon" href="../img/Logo.ico">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
<link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css"><link rel="stylesheet" href="../css/admin-extra.css?v=4"></head>
<body class="admin-premium"><div class="admin-layout"><?php adminSidebar('cupons'); ?>
<main class="admin-content">
<header class="admin-head"><div><span class="eyebrow">MS Studio / Promoções</span><h1>Cupons de desconto</h1><p class="muted">Crie códigos para a agenda, para a loja ou para os dois. O cliente digita o código ao marcar o horário ou no carrinho.</p></div></header>
<?php adminNotice((string) ($_GET['erro'] ?? ''), (string) ($_GET['sucesso'] ?? '')); ?>
<section class="admin-mini-stats">
  <div class="stat-card"><span>Cupons valendo</span><strong><?= $ativos ?></strong></div>
  <div class="stat-card"><span>Vezes usados</span><strong><?= $usosTotal ?></strong></div>
  <div class="stat-card"><span>Desconto dado</span><strong><?= msMoney($descontoTotal) ?></strong></div>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Novo cupom</span><h2 class="section-title">CRIAR CUPOM</h2></div><p>O código é guardado em maiúsculas. Deixe validade e limite em branco para não ter.</p></div>
  <form method="POST" action="cupom_action.php" class="admin-product-form">
    <?= csrfField() ?><input type="hidden" name="acao" value="criar">
    <div class="field-ms"><label for="c_codigo">Código *</label><input id="c_codigo" class="control-ms upper" name="codigo" maxlength="30" pattern="[A-Za-z0-9_\-]{3,30}" required placeholder="Ex.: PRIMEIROCORTE"><small class="muted">3 a 30 letras, números, - ou _</small></div>
    <div class="field-ms"><label for="c_tipo">Tipo de desconto *</label><select id="c_tipo" class="control-ms" name="tipo"><option value="percentual">Porcentagem (%)</option><option value="valor">Valor fixo (R$)</option></select></div>
    <div class="field-ms"><label for="c_valor">Desconto *</label><input id="c_valor" class="control-ms" type="number" name="valor" min="0.01" max="9999.99" step="0.01" required placeholder="Ex.: 10"></div>
    <div class="field-ms"><label for="c_aplica">Vale para *</label><select id="c_aplica" class="control-ms" name="aplica_em"><option value="tudo">Serviços e loja</option><option value="servicos">Só serviços (agenda)</option><option value="loja">Só loja</option></select></div>
    <div class="field-ms"><label for="c_validade">Válido até</label><input id="c_validade" class="control-ms" type="date" name="valido_ate" min="<?= msEscape($hoje) ?>"></div>
    <div class="field-ms"><label for="c_usos">Limite de usos</label><input id="c_usos" class="control-ms" type="number" name="usos_max" min="1" max="100000" placeholder="Sem limite"></div>
    <div class="field-ms form-boolean form-wide"><label><input type="checkbox" name="por_cliente" value="1"> Cada cliente só pode usar uma vez</label><label><input type="checkbox" name="ativo" value="1" checked> Ativo</label></div>
    <button class="btn-ms primary form-wide" type="submit"><i class="fa-solid fa-ticket"></i> Criar cupom</button>
  </form>
</section>

<section class="panel-ms">
  <div class="section-head"><div><span class="eyebrow">Seus cupons</span><h2 class="section-title">CUPONS CRIADOS</h2></div><p>Um cupom que já foi usado não pode ser apagado, só desativado, para o histórico continuar certo.</p></div>
  <?php if (!$cupons): ?>
    <div class="empty-shop compact"><i class="fa-solid fa-ticket"></i><h3>Nenhum cupom ainda.</h3><p>Crie o primeiro no formulário acima.</p></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table-ms">
    <thead><tr><th>Código</th><th>Desconto</th><th>Vale para</th><th>Validade</th><th>Usos</th><th>Situação</th><th>Ações</th></tr></thead>
    <tbody>
    <?php foreach ($cupons as $c):
      $usos = (int) $c['usos_agenda'] + (int) $c['usos_loja'];
      $vencido = $c['valido_ate'] !== null && $c['valido_ate'] < $hoje;
      $esgotado = $c['usos_max'] !== null && $usos >= (int) $c['usos_max'];
      $situacao = !(int) $c['ativo'] ? ['Desativado', 'cancelado'] : ($vencido ? ['Vencido', 'cancelado'] : ($esgotado ? ['Esgotado', 'pendente'] : ['Valendo', 'confirmado']));
    ?>
      <tr>
        <td><strong class="mono"><?= msEscape($c['codigo']) ?></strong><?php if ((int) $c['por_cliente']): ?><div class="muted">1 vez por cliente</div><?php endif; ?></td>
        <td><?= msEscape(msCouponLabel($c)) ?></td>
        <td><?= msEscape($aplicaLabel[$c['aplica_em']] ?? $c['aplica_em']) ?></td>
        <td><?= $c['valido_ate'] ? msEscape(date('d/m/Y', strtotime((string) $c['valido_ate']))) : '<span class="muted">Sem validade</span>' ?></td>
        <td><?= $usos ?><?= $c['usos_max'] !== null ? ' de ' . (int) $c['usos_max'] : '' ?><div class="muted"><?= (int) $c['usos_agenda'] ?> agenda · <?= (int) $c['usos_loja'] ?> loja · <?= msMoney((float) $c['total_desconto']) ?></div></td>
        <td><span class="status <?= $situacao[1] ?>"><?= $situacao[0] ?></span></td>
        <td>
          <div class="row-actions">
            <details class="inline-edit"><summary class="btn-ms ghost">Editar</summary>
              <form method="POST" action="cupom_action.php" class="inline-edit__form">
                <?= csrfField() ?><input type="hidden" name="acao" value="editar"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                <label>Tipo<select class="control-ms" name="tipo"><option value="percentual" <?= $c['tipo'] === 'percentual' ? 'selected' : '' ?>>%</option><option value="valor" <?= $c['tipo'] === 'valor' ? 'selected' : '' ?>>R$</option></select></label>
                <label>Desconto<input class="control-ms" type="number" name="valor" min="0.01" max="9999.99" step="0.01" value="<?= number_format((float) $c['valor'], 2, '.', '') ?>" required></label>
                <label>Vale para<select class="control-ms" name="aplica_em"><?php foreach ($aplicaLabel as $k => $l): ?><option value="<?= $k ?>" <?= $c['aplica_em'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
                <label>Válido até<input class="control-ms" type="date" name="valido_ate" value="<?= msEscape((string) $c['valido_ate']) ?>"></label>
                <label>Limite de usos<input class="control-ms" type="number" name="usos_max" min="1" max="100000" value="<?= $c['usos_max'] !== null ? (int) $c['usos_max'] : '' ?>" placeholder="Sem limite"></label>
                <label class="check"><input type="checkbox" name="por_cliente" value="1" <?= (int) $c['por_cliente'] ? 'checked' : '' ?>> 1 vez por cliente</label>
                <label class="check"><input type="checkbox" name="ativo" value="1" <?= (int) $c['ativo'] ? 'checked' : '' ?>> Ativo</label>
                <button class="btn-ms primary" type="submit">Salvar</button>
              </form>
            </details>
            <?php if ($usos === 0): ?>
              <form method="POST" action="cupom_action.php" onsubmit="return confirm('Apagar o cupom <?= msEscape($c['codigo']) ?>?')"><?= csrfField() ?><input type="hidden" name="acao" value="apagar"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>"><button class="btn-ms danger" type="submit">Apagar</button></form>
            <?php endif; ?>
          </div>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
</main></div><script src="../js/premium.js" defer></script></body></html>
