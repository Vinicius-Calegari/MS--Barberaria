<?php

declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/_ui.php';
require_once __DIR__ . '/../config/database.php';

requireAdmin();

$servicos = require __DIR__ . '/../config/services.php';
$pdo = getDBConnection();
$tz = new DateTimeZone('America/Sao_Paulo');
$hoje = new DateTimeImmutable('today', $tz);
$agora = new DateTimeImmutable('now', $tz);
$dataFiltro = trim((string) ($_GET['data'] ?? $hoje->format('Y-m-d')));
$statusFiltro = trim((string) ($_GET['status'] ?? ''));
$busca = trim((string) ($_GET['q'] ?? ''));
$erro = trim((string) ($_GET['erro'] ?? ''));
$sucesso = trim((string) ($_GET['sucesso'] ?? ''));

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dataFiltro)) {
    $dataFiltro = $hoje->format('Y-m-d');
}
$statuses = ['pendente', 'confirmado', 'cancelado'];
if ($statusFiltro !== '' && !in_array($statusFiltro, $statuses, true)) {
    $statusFiltro = '';
}

$totalClientes = (int) $pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();

$stmtHoje = $pdo->prepare("SELECT a.*, u.nome, u.email, u.telefone FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id WHERE DATE(a.data_agendamento) = ? ORDER BY a.data_agendamento ASC");
$stmtHoje->execute([$hoje->format('Y-m-d')]);
$agendaHoje = $stmtHoje->fetchAll();
$totalHoje = count(array_filter($agendaHoje, fn($a) => $a['status'] !== 'cancelado'));
$pendentesHoje = count(array_filter($agendaHoje, fn($a) => $a['status'] === 'pendente'));
$compareceramHoje = count(array_filter($agendaHoje, fn($a) => ($a['comparecimento'] ?? 'aguardando') === 'compareceu'));
$receitaPrevistaHoje = 0.0;
$receitaRealizadaHoje = 0.0;
foreach ($agendaHoje as $item) {
    $valor = $item['preco_cobrado'] !== null
        ? (float) $item['preco_cobrado']
        : (isset($servicos[$item['servico']]) ? (float) $servicos[$item['servico']]['preco'] : 0.0);
    if ($item['status'] !== 'cancelado') {
        $receitaPrevistaHoje += $valor;
    }
    if (($item['comparecimento'] ?? 'aguardando') === 'compareceu') {
        $receitaRealizadaHoje += $valor;
    }
}

// Requests waiting for the barbershop, from any day: confirming sends the client an e-mail.
$stmtPend = $pdo->prepare("SELECT a.id, a.servico, a.data_agendamento, a.preco_cobrado, a.bc_pago, u.nome, u.telefone
    FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id
    WHERE a.status = 'pendente' AND a.data_agendamento >= ? ORDER BY a.data_agendamento ASC LIMIT 30");
$stmtPend->execute([$agora->format('Y-m-d H:i:s')]);
$paraConfirmar = $stmtPend->fetchAll();

$inicioMes = $hoje->modify('first day of this month')->format('Y-m-d 00:00:00');
$fimMes = $hoje->modify('first day of next month')->format('Y-m-d 00:00:00');
$stmtMes = $pdo->prepare("SELECT COUNT(*) FROM agendamentos WHERE data_agendamento >= ? AND data_agendamento < ? AND status <> 'cancelado'");
$stmtMes->execute([$inicioMes, $fimMes]);
$totalMes = (int) $stmtMes->fetchColumn();

$sql = "SELECT a.id, a.servico, a.barbeiro, a.data_agendamento, a.preco_cobrado, a.desconto, a.bc_pago, a.status, a.comparecimento, a.compareceu_em, a.observacoes,
               u.nome, u.email, u.telefone, c.codigo cupom
        FROM agendamentos a
        JOIN usuarios u ON u.id = a.usuario_id
        LEFT JOIN ms_cupons c ON c.id = a.cupom_id
        WHERE DATE(a.data_agendamento) = ?";
$params = [$dataFiltro];
if ($statusFiltro !== '') {
    $sql .= ' AND a.status = ?';
    $params[] = $statusFiltro;
}
if ($busca !== '') {
    $sql .= ' AND (u.nome LIKE ? OR u.email LIKE ? OR u.telefone LIKE ? OR a.servico LIKE ?)';
    $like = '%' . $busca . '%';
    array_push($params, $like, $like, $like, $like);
}
$sql .= ' ORDER BY a.data_agendamento ASC LIMIT 100';
$stmtAgenda = $pdo->prepare($sql);
$stmtAgenda->execute($params);
$agenda = $stmtAgenda->fetchAll();

$clientes = $pdo->query("SELECT u.id, u.nome, u.email, u.telefone, u.data_cadastro,
    COUNT(a.id) AS total_agendamentos,
    MAX(a.data_agendamento) AS ultimo_agendamento
    FROM usuarios u
    LEFT JOIN agendamentos a ON a.usuario_id = u.id
    GROUP BY u.id
    ORDER BY u.data_cadastro DESC
    LIMIT 10")->fetchAll();

$commerceCounts=msShopCounts($pdo);
$monthReport=msReport($pdo,new DateTimeImmutable($inicioMes,$tz),new DateTimeImmutable($fimMes,$tz));

function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
function statusClass(string $status): string { return in_array($status, ['pendente','confirmado','cancelado'], true) ? $status : 'pendente'; }
function attendanceClass(string $status): string {
    return match ($status) {
        'compareceu' => 'confirmado',
        'faltou' => 'cancelado',
        default => 'pendente',
    };
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow">
    <title>Dashboard | MS Barbearia</title>
    <link rel="icon" href="../img/Logo.ico">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <link rel="stylesheet" href="../css/rework.css"><link rel="stylesheet" href="../css/premium.css">
</head>
<body class="admin-premium">
<div class="admin-layout">
    <?php adminSidebar('dashboard'); ?>

    <main class="admin-content" id="dashboard">
        <header class="admin-head">
            <div><span class="eyebrow">Operação</span><h1>Visão geral</h1><p class="muted" style="margin:4px 0 0">Agenda, loja, financeiro e atendimento em um único lugar.</p></div>
            <div class="status confirmado"><i class="fa-solid fa-circle" style="font-size:.45rem;margin-right:6px"></i> sistema online</div>
        </header>

        <?php if ($erro !== ''): ?><div class="alert-ms error"><?= h($erro) ?></div><?php endif; ?>
        <?php if ($sucesso !== ''): ?><div class="alert-ms success"><?= h($sucesso) ?></div><?php endif; ?>

        <section class="stats-grid">
            <article class="stat-card"><i class="fa-solid fa-calendar-check"></i><span>Atendimentos hoje</span><strong><?= $totalHoje ?></strong></article>
            <article class="stat-card"><i class="fa-solid fa-user-check"></i><span>Compareceram hoje</span><strong><?= $compareceramHoje ?></strong></article>
            <article class="stat-card"><i class="fa-solid fa-clock"></i><span>Pendentes hoje</span><strong><?= $pendentesHoje ?></strong></article>
            <article class="stat-card"><i class="fa-solid fa-brazilian-real-sign"></i><span>Receita prevista</span><strong>R$ <?= number_format($receitaPrevistaHoje, 2, ',', '.') ?></strong></article>
            <article class="stat-card"><i class="fa-solid fa-sack-dollar"></i><span>Receita realizada</span><strong>R$ <?= number_format($receitaRealizadaHoje, 2, ',', '.') ?></strong></article>
            <article class="stat-card"><i class="fa-solid fa-users"></i><span>Clientes cadastrados</span><strong><?= $totalClientes ?></strong><small class="muted"><?= $totalMes ?> reservas no mês</small></article>
        </section>

        <section class="admin-mini-stats" aria-label="Resultados comerciais">
          <article class="stat-card"><i class="fa-solid fa-bag-shopping"></i><span>Vendas de produtos no mês</span><strong><?= msMoney($monthReport['produtos']) ?></strong></article>
          <article class="stat-card"><i class="fa-solid fa-receipt"></i><span>Despesas no mês</span><strong><?= msMoney($monthReport['despesas']) ?></strong></article>
          <article class="stat-card"><i class="fa-solid fa-coins"></i><span>Resultado operacional estimado</span><strong><?= msMoney($monthReport['resultado']) ?></strong></article>
        </section>
        <section class="dashboard-links">
          <a class="dashboard-link" href="produtos.php"><i class="fa-solid fa-shirt"></i><span><strong>Produtos & estoque</strong><small><?= $commerceCounts['produtos'] ?> produto(s) · <?= $commerceCounts['estoque_baixo'] ?> com baixo estoque</small></span><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
          <a class="dashboard-link" href="vendas.php"><i class="fa-solid fa-bag-shopping"></i><span><strong>Pedidos e vendas</strong><small><?= $commerceCounts['pedidos_pendentes'] ?> aguardando confirmação</small></span><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
          <a class="dashboard-link" href="financeiro.php"><i class="fa-solid fa-chart-line"></i><span><strong>Gestão financeira</strong><small>Receita, despesas e resultado</small></span><i class="fa-solid fa-arrow-up-right-from-square"></i></a>
        </section>
        <?php if ($paraConfirmar): ?>
        <section class="panel-ms" id="confirmar" style="margin-bottom:18px">
            <div class="section-head" style="margin-bottom:14px"><div><span class="eyebrow">Agenda</span><h2 class="section-title" style="font-size:2.2rem">Para confirmar</h2></div><span class="muted"><?= count($paraConfirmar) ?> pedido(s). Ao confirmar ou cancelar, o cliente recebe um e-mail.</span></div>
            <div class="table-wrap">
                <table class="table-ms">
                    <thead><tr><th>Quando</th><th>Cliente</th><th>Serviço</th><th>Ações</th></tr></thead>
                    <tbody>
                    <?php foreach ($paraConfirmar as $p): $dp = new DateTimeImmutable((string) $p['data_agendamento'], $tz); ?>
                        <tr>
                            <td><strong><?= h($dp->format('d/m')) ?> às <?= h($dp->format('H:i')) ?></strong><div class="muted"><?= h(['domingo','segunda','terça','quarta','quinta','sexta','sábado'][(int) $dp->format('w')]) ?></div></td>
                            <td><strong><?= h((string) $p['nome']) ?></strong><div class="muted"><?= h((string) $p['telefone']) ?></div></td>
                            <td><?= h((string) $p['servico']) ?><div class="muted"><?= (int) $p['bc_pago'] > 0 ? 'Pago com ' . (int) $p['bc_pago'] . ' BarberCoins' : 'R$ ' . number_format((float) $p['preco_cobrado'], 2, ',', '.') ?></div></td>
                            <td>
                                <div class="row-actions">
                                    <form method="POST" action="action.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="acao" value="confirmar"><button class="btn-ms success"><i class="fa-solid fa-check"></i>Confirmar</button></form>
                                    <form method="POST" action="action.php" onsubmit="return confirm('Cancelar este agendamento? O cliente recebe um e-mail.')"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="acao" value="cancelar"><button class="btn-ms danger">Cancelar</button></form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?php endif; ?>
        <section class="panel-ms" id="agenda" style="margin-bottom:18px">
            <div class="section-head" style="margin-bottom:18px"><div><span class="eyebrow">Agenda</span><h2 class="section-title" style="font-size:2.2rem">Atendimentos</h2></div><span class="muted"><?= count($agenda) ?> resultado(s)</span></div>
            <form class="admin-filters" method="GET">
                <input class="control-ms" type="date" name="data" value="<?= h($dataFiltro) ?>">
                <select class="control-ms" name="status">
                    <option value="">Todos os status</option>
                    <?php foreach ($statuses as $st): ?><option value="<?= $st ?>" <?= $statusFiltro === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
                </select>
                <input class="control-ms" name="q" value="<?= h($busca) ?>" placeholder="Cliente, e-mail, telefone...">
                <button class="btn-ms ghost" type="submit"><i class="fa-solid fa-filter"></i>Filtrar</button>
            </form>
            <div class="table-wrap">
                <table class="table-ms">
                    <thead><tr><th>Horário</th><th>Cliente</th><th>Serviço</th><th>Status</th><th>Comparecimento</th><th>Ações</th></tr></thead>
                    <tbody>
                    <?php if (!$agenda): ?><tr><td colspan="6" class="muted">Nenhum agendamento encontrado para os filtros selecionados.</td></tr><?php endif; ?>
                    <?php foreach ($agenda as $item): ?>
                        <?php
                            $dataItem = new DateTimeImmutable((string)$item['data_agendamento'], $tz);
                            $podeMarcarPresenca = $dataItem <= $agora && $item['status'] !== 'cancelado';
                            $valorItem = $item['preco_cobrado'] !== null ? (float)$item['preco_cobrado'] : (isset($servicos[$item['servico']]) ? (float)$servicos[$item['servico']]['preco'] : 0.0);
                        ?>
                        <tr>
                            <td><strong><?= h($dataItem->format('H:i')) ?></strong><div class="muted"><?= h($dataItem->format('d/m/Y')) ?></div></td>
                            <td><strong><?= h((string)$item['nome']) ?></strong><div class="muted"><?= h((string)$item['telefone']) ?><br><?= h((string)$item['email']) ?></div></td>
                            <td><?= h((string)$item['servico']) ?><div class="muted"><?php if ((int)($item['bc_pago'] ?? 0) > 0): ?>Pago com <?= (int)$item['bc_pago'] ?> BarberCoins<?php else: ?>R$ <?= number_format($valorItem,2,',','.') ?><?php if ((float)($item['desconto'] ?? 0) > 0): ?><br>Cupom <?= h((string)$item['cupom']) ?> (−R$ <?= number_format((float)$item['desconto'],2,',','.') ?>)<?php endif; ?><?php endif; ?></div></td>
                            <td><span class="status <?= statusClass((string)$item['status']) ?>"><?= h((string)$item['status']) ?></span></td>
                            <td><span class="status <?= attendanceClass((string)($item['comparecimento'] ?? 'aguardando')) ?>"><?= h((string)($item['comparecimento'] ?? 'aguardando')) ?></span></td>
                            <td>
                                <div class="row-actions">
                                    <?php if ($item['status'] !== 'confirmado'): ?><form method="POST" action="action.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="acao" value="confirmar"><button class="btn-ms success">Confirmar</button></form><?php endif; ?>
                                    <?php if ($item['status'] !== 'cancelado'): ?><form method="POST" action="action.php" onsubmit="return confirm('Cancelar este agendamento?')"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="acao" value="cancelar"><button class="btn-ms danger">Cancelar</button></form><?php else: ?><form method="POST" action="action.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="acao" value="reabrir"><button class="btn-ms ghost">Reabrir</button></form><?php endif; ?>
                                    <?php if ($podeMarcarPresenca && ($item['comparecimento'] ?? 'aguardando') === 'aguardando'): ?>
                                        <form method="POST" action="action.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="acao" value="compareceu"><button class="btn-ms success"><i class="fa-solid fa-check"></i>Veio</button></form>
                                        <form method="POST" action="action.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="acao" value="faltou"><button class="btn-ms danger"><i class="fa-solid fa-user-slash"></i>Faltou</button></form>
                                    <?php elseif (($item['comparecimento'] ?? 'aguardando') !== 'aguardando'): ?>
                                        <form method="POST" action="action.php"><?= csrfField() ?><input type="hidden" name="id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="acao" value="limpar_comparecimento"><button class="btn-ms ghost">Corrigir presença</button></form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-columns">
            <div class="panel-ms" id="servicos">
                <div class="section-head" style="margin-bottom:18px"><div><span class="eyebrow">Catálogo</span><h2 class="section-title" style="font-size:2.2rem">Preços dos serviços</h2></div><span class="muted">Altera site e novas reservas</span></div>
                <div class="table-wrap">
                    <table class="table-ms">
                        <thead><tr><th>Serviço</th><th>Duração</th><th>Preço atual</th><th>Novo preço</th></tr></thead>
                        <tbody>
                        <?php foreach ($servicos as $nome => $dados): ?>
                            <tr>
                                <td><strong><?= h($nome) ?></strong></td>
                                <td>~<?= (int)$dados['duracao'] ?> min</td>
                                <td>R$ <?= number_format((float)$dados['preco'],2,',','.') ?></td>
                                <td>
                                    <form method="POST" action="service_action.php" class="row-actions">
                                        <?= csrfField() ?>
                                        <input type="hidden" name="nome" value="<?= h($nome) ?>">
                                        <input class="control-ms" style="width:130px;min-height:38px" type="number" step="0.01" min="0" max="9999.99" name="preco" value="<?= number_format((float)$dados['preco'],2,'.','') ?>" required>
                                        <button class="btn-ms primary" type="submit">Salvar</button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <p class="muted" style="font-size:.8rem;margin:16px 0 0">Mudanças de preço afetam o catálogo e apenas reservas novas. Reservas antigas mantêm o valor histórico salvo no momento do agendamento.</p>
            </div>

            <aside class="panel-ms" id="clientes">
                <div style="margin-bottom:18px"><span class="eyebrow">CRM básico</span><h2 class="section-title" style="font-size:2.2rem">Clientes recentes</h2></div>
                <div class="customer-list">
                    <?php foreach ($clientes as $cliente): ?>
                        <div class="customer"><strong><?= h((string)$cliente['nome']) ?></strong><span><?= h((string)$cliente['telefone']) ?> · <?= (int)$cliente['total_agendamentos'] ?> agendamento(s)</span><span><?= h((string)$cliente['email']) ?></span></div>
                    <?php endforeach; ?>
                </div>
            </aside>
        </section>
    </main>
</div>
</body>
</html>
