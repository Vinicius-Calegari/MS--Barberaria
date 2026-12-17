<?php

declare(strict_types=1);

require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/loyalty.php';
require_once __DIR__ . '/config/site-layout.php';

startSecureSession();
$servicos = require __DIR__ . '/config/services.php';
$pdo = getDBConnection();
$uid = isset($_SESSION['usuario']['id']) ? (int) $_SESSION['usuario']['id'] : 0;
$erro = trim((string) ($_GET['erro'] ?? ''));
$sucesso = trim((string) ($_GET['sucesso'] ?? ''));

function bcVoltar(string $tipo, string $msg): never
{
    header('Location: barbercoins.php?' . http_build_query([$tipo => $msg]));
    exit;
}

// Redeem a product with coins.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    if ($uid === 0) {
        header('Location: login.php?erro=' . rawurlencode('Entre na sua conta para trocar BarberCoins.'));
        exit;
    }
    $acao = (string) ($_POST['acao'] ?? '');
    $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
    if (!$id || $id < 1) {
        bcVoltar('erro', 'Item inválido.');
    }
    try {
        $pdo->beginTransaction();
        msCoinsLock($pdo, $uid);
        if ($acao === 'resgatar') {
            $st = $pdo->prepare("SELECT id, nome, estoque, bc_custo FROM ms_produtos WHERE id = ? AND ativo = 1 AND categoria NOT LIKE '% · DEMO' AND bc_custo > 0 FOR UPDATE");
            $st->execute([$id]);
            $p = $st->fetch();
            if (!$p || (int) $p['estoque'] < 1) {
                throw new DomainException('Esse produto não está disponível para troca agora.');
            }
            $custo = (int) $p['bc_custo'];
            if (msCoinsBalance($pdo, $uid) < $custo) {
                throw new DomainException('Você ainda não tem BarberCoins suficientes para esse produto.');
            }
            $pdo->prepare('UPDATE ms_produtos SET estoque = estoque - 1 WHERE id = ?')->execute([$id]);
            $pdo->prepare('INSERT INTO ms_barbercoins_resgates (usuario_id, produto_id, nome_snapshot, custo) VALUES (?, ?, ?, ?)')
                ->execute([$uid, $id, (string) $p['nome'], $custo]);
            $resgateId = (int) $pdo->lastInsertId();
            msCoinsAdd($pdo, $uid, -$custo, 'resgate', $resgateId, 'Troca: ' . (string) $p['nome']);
            $pdo->commit();
            bcVoltar('sucesso', 'Troca feita! Retire "' . $p['nome'] . '" na barbearia. O número da troca é #' . $resgateId . '.');
        }
        if ($acao === 'cancelar') {
            $st = $pdo->prepare("SELECT id, produto_id FROM ms_barbercoins_resgates WHERE id = ? AND usuario_id = ? AND status = 'pendente' FOR UPDATE");
            $st->execute([$id, $uid]);
            $r = $st->fetch();
            if (!$r) {
                throw new DomainException('Essa troca não pode mais ser cancelada.');
            }
            $pdo->prepare("UPDATE ms_barbercoins_resgates SET status = 'cancelado', finalizado_em = NOW() WHERE id = ?")->execute([$id]);
            $pdo->prepare('UPDATE ms_produtos SET estoque = estoque + 1 WHERE id = ?')->execute([(int) $r['produto_id']]);
            msCoinsRemove($pdo, 'resgate', (int) $id);
            $pdo->commit();
            bcVoltar('sucesso', 'Troca cancelada. As BarberCoins voltaram para o seu saldo.');
        }
        throw new DomainException('Ação inválida.');
    } catch (DomainException $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        bcVoltar('erro', $e->getMessage());
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        error_log('Falha na troca de BarberCoins: ' . $e->getMessage());
        bcVoltar('erro', 'Não foi possível concluir a troca agora.');
    }
}

$produtos = $pdo->query("SELECT id, nome, categoria, tamanho, estoque, bc_custo FROM ms_produtos WHERE ativo = 1 AND categoria NOT LIKE '% · DEMO' AND bc_custo > 0 ORDER BY bc_custo ASC, nome ASC")->fetchAll();
$servicosTroca = array_filter($servicos, fn($s) => ($s['bc_custo'] ?? 0) > 0);
uasort($servicosTroca, fn($a, $b) => $a['bc_custo'] <=> $b['bc_custo']);
$ganhos = array_filter(array_map(fn($s) => (int) ($s['bc_ganho'] ?? 0), $servicos));

$saldo = 0;
$extrato = [];
$resgates = [];
if ($uid > 0) {
    $saldo = msCoinsBalance($pdo, $uid);
    $st = $pdo->prepare('SELECT quantidade, descricao, criado_em FROM ms_barbercoins_mov WHERE usuario_id = ? ORDER BY criado_em DESC, id DESC LIMIT 30');
    $st->execute([$uid]);
    $extrato = $st->fetchAll();
    $st = $pdo->prepare('SELECT id, nome_snapshot, custo, status, criado_em FROM ms_barbercoins_resgates WHERE usuario_id = ? ORDER BY criado_em DESC, id DESC LIMIT 20');
    $st->execute([$uid]);
    $resgates = $st->fetchAll();
}
$statusResgate = ['pendente' => 'Retirar na barbearia', 'entregue' => 'Entregue', 'cancelado' => 'Cancelada'];
$badgeResgate = ['pendente' => 'pendente', 'entregue' => 'confirmado', 'cancelado' => 'cancelado'];

siteHead('BarberCoins | MS Barbearia', 'BarberCoins: a cada serviço na MS Barbearia você ganha moedas e troca por cortes e produtos da loja.');
siteHeader('coins');
?>
<main class="page">
  <div class="wrap">
    <div class="coins-hero">
      <div class="page__head" style="margin:0">
        <h1>BarberCoins</h1>
        <p>A cada serviço feito na MS você ganha BarberCoins. Juntou o bastante, troca por um corte ou por um produto da loja.</p>
      </div>
      <?php if ($uid > 0): ?>
        <div class="coins-balance" aria-label="Seu saldo">
          <span class="coin" aria-hidden="true">BC</span>
          <div><small>Seu saldo</small><strong><?= number_format($saldo, 0, ',', '.') ?></strong></div>
        </div>
      <?php else: ?>
        <a class="btn btn--red" href="login.php">Entrar para ver seu saldo</a>
      <?php endif; ?>
    </div>

    <?php if ($erro !== ''): ?><div class="alert alert--err" role="alert"><?= siteE($erro) ?></div><?php endif; ?>
    <?php if ($sucesso !== ''): ?><div class="alert alert--ok" role="status"><?= siteE($sucesso) ?></div><?php endif; ?>

    <ol class="coins-how">
      <li><strong>Faça um serviço</strong><span class="muted">As moedas entram quando a barbearia marca que você veio<?= $ganhos ? ': de ' . min($ganhos) . ' a ' . max($ganhos) . ' por serviço' : '' ?>.</span></li>
      <li><strong>Acompanhe o saldo</strong><span class="muted">Tudo o que entra e sai aparece no seu extrato, aqui embaixo.</span></li>
      <li><strong>Troque</strong><span class="muted">Serviços você paga com moedas ao marcar o horário. Produtos você troca aqui e retira na barbearia.</span></li>
    </ol>

    <div class="booking">
      <section class="panel" aria-labelledby="t-trocar">
        <h2 id="t-trocar">O que dá para trocar</h2>

        <?php if ($servicosTroca): ?>
          <h3 class="muted" style="font-size:1rem;margin:14px 0 10px">Serviços</h3>
          <ul class="reward-list">
            <?php foreach ($servicosTroca as $nome => $s): $custo = (int) $s['bc_custo']; ?>
              <li class="reward">
                <div><strong><?= siteE($nome) ?></strong><small>Vale R$ <?= number_format((float) $s['preco'], 2, ',', '.') ?></small></div>
                <div class="reward__act">
                  <span class="reward__cost"><?= $custo ?> BC</span>
                  <?php if ($uid > 0 && $saldo >= $custo): ?>
                    <a class="btn btn--small btn--red" href="agendamento.php?servico=<?= rawurlencode($nome) ?>">Marcar</a>
                  <?php elseif ($uid > 0): ?>
                    <span class="muted" style="font-size:.85rem">Faltam <?= $custo - $saldo ?></span>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <h3 class="muted" style="font-size:1rem;margin:22px 0 10px">Produtos da loja</h3>
        <?php if (!$produtos): ?>
          <p class="muted">Ainda não tem produto disponível para troca. Assim que a barbearia cadastrar, ele aparece aqui.</p>
        <?php else: ?>
          <ul class="reward-list">
            <?php foreach ($produtos as $p): $custo = (int) $p['bc_custo']; $semEstoque = (int) $p['estoque'] < 1; ?>
              <li class="reward">
                <div><strong><?= siteE($p['nome']) ?></strong><small><?= siteE($p['categoria']) ?> · <?= siteE($p['tamanho']) ?><?= $semEstoque ? ' · sem estoque' : '' ?></small></div>
                <div class="reward__act">
                  <span class="reward__cost"><?= $custo ?> BC</span>
                  <?php if ($uid > 0 && !$semEstoque && $saldo >= $custo): ?>
                    <form method="POST" onsubmit="return confirm('Trocar <?= $custo ?> BarberCoins por <?= siteE(addslashes((string) $p['nome'])) ?>?')">
                      <?= csrfField() ?><input type="hidden" name="acao" value="resgatar"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                      <button class="btn btn--small btn--red" type="submit">Trocar</button>
                    </form>
                  <?php elseif ($uid > 0 && !$semEstoque): ?>
                    <span class="muted" style="font-size:.85rem">Faltam <?= $custo - $saldo ?></span>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <aside class="panel" aria-labelledby="t-extrato">
        <?php if ($resgates): ?>
          <h2>Suas trocas</h2>
          <ul class="visits" style="margin-bottom:22px">
            <?php foreach ($resgates as $r): ?>
              <li class="visit">
                <div class="visit__head">
                  <div><strong><?= siteE($r['nome_snapshot']) ?></strong><span class="muted">#<?= (int) $r['id'] ?> · <?= (int) $r['custo'] ?> BC · <?= siteE(date('d/m', strtotime((string) $r['criado_em']))) ?></span></div>
                  <span class="badge badge--<?= $badgeResgate[$r['status']] ?? 'pendente' ?>"><?= siteE($statusResgate[$r['status']] ?? $r['status']) ?></span>
                </div>
                <?php if ($r['status'] === 'pendente'): ?>
                  <form method="POST" onsubmit="return confirm('Cancelar a troca e receber as moedas de volta?')">
                    <?= csrfField() ?><input type="hidden" name="acao" value="cancelar"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <button class="btn btn--small btn--danger" type="submit">Cancelar troca</button>
                  </form>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>

        <h2 id="t-extrato">Extrato</h2>
        <?php if ($uid === 0): ?>
          <p class="muted">Entre na sua conta para ver o extrato.</p>
        <?php elseif (!$extrato): ?>
          <p class="muted">Nada por aqui ainda. Suas primeiras moedas chegam depois do próximo serviço.</p>
        <?php else: ?>
          <ul class="ledger">
            <?php foreach ($extrato as $m): $q = (int) $m['quantidade']; ?>
              <li>
                <span><?= siteE($m['descricao']) ?><small><?= siteE(date('d/m/Y', strtotime((string) $m['criado_em']))) ?></small></span>
                <span class="<?= $q >= 0 ? 'plus' : 'minus' ?>"><?= $q >= 0 ? '+' : '−' ?><?= abs($q) ?></span>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </aside>
    </div>
    <p class="muted" style="margin-top:22px;font-size:.88rem">BarberCoins são pontos de fidelidade da MS Barbearia: valem só aqui, não têm valor em dinheiro e não podem ser vendidas ou transferidas.</p>
  </div>
</main>
<?php siteFooter(); ?>
