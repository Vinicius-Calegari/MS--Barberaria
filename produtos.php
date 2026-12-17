<?php
declare(strict_types=1);
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/commerce.php';
require_once __DIR__ . '/config/site-layout.php';
startSecureSession();
$pdo=getDBConnection();
$categoria=trim((string)($_GET['categoria']??''));
$termo=mb_substr(trim((string)($_GET['q']??'')),0,80);
$cats=$pdo->query("SELECT DISTINCT categoria FROM ms_produtos WHERE ativo=1 AND (estoque>0 OR categoria LIKE '% · DEMO') ORDER BY categoria")->fetchAll(PDO::FETCH_COLUMN);
$sql="SELECT id,nome,descricao,categoria,tamanho,preco,estoque,destaque,bc_custo,(imagem IS NOT NULL) tem_imagem FROM ms_produtos WHERE ativo=1 AND (estoque>0 OR categoria LIKE '% · DEMO')";
$args=[];
if($categoria!==''&&in_array($categoria,$cats,true)){$sql.=" AND categoria=?";$args[]=$categoria;}
if($termo!==''){$sql.=" AND (nome LIKE ? OR descricao LIKE ?)";$args[]='%'.$termo.'%';$args[]='%'.$termo.'%';}
$sql.=" ORDER BY destaque DESC, criado_em DESC LIMIT 100";
$stmt=$pdo->prepare($sql);$stmt->execute($args);$produtos=$stmt->fetchAll();
?>
<?php
siteHead('Loja | MS Barbearia', 'Loja da MS Barbearia em ' . msCidadeUf() . ': bonés, camisetas e moletons. Pedido pelo WhatsApp, sem pagamento online.');
siteHeader('loja');
$filtrando = $termo !== '' || $categoria !== '';
?>
<main class="page">
  <div class="wrap">
    <div class="section__head" style="margin-bottom:18px">
      <div class="page__head">
        <h1>Loja MS</h1>
        <p>Escolha as peças, mande o pedido pelo WhatsApp e combine a retirada na barbearia. Sem pagamento pelo site.</p>
      </div>
      <button type="button" class="btn" data-open-cart aria-label="Abrir sacola"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Sacola <span class="badge badge--confirmado" data-cart-count>0</span></button>
    </div>

    <p class="alert" style="background:var(--surface-2);color:var(--ink-2)"><strong>Vitrine conceito:</strong> as peças marcadas como conceito são exemplos, sem estoque. Peças reais aparecem aqui quando a barbearia cadastrar no painel.</p>

    <form class="store-filters" action="produtos.php" method="GET" role="search">
      <label class="sr-only" for="q">Buscar</label>
      <input class="control" id="q" name="q" type="search" placeholder="Buscar peça" value="<?= msEscape($termo) ?>" maxlength="80">
      <label class="sr-only" for="categoria">Categoria</label>
      <select class="control" id="categoria" name="categoria">
        <option value="">Todas as categorias</option>
        <?php foreach ($cats as $cat): ?><option value="<?= msEscape($cat) ?>" <?= $categoria === $cat ? 'selected' : '' ?>><?= msEscape(str_replace(' · DEMO', '', $cat)) ?></option><?php endforeach; ?>
      </select>
      <button class="btn" type="submit">Filtrar</button>
    </form>

    <?php if (!$produtos): ?>
      <div class="panel" style="text-align:center;margin-top:20px">
        <h2><?= $filtrando ? 'Nada encontrado' : 'As peças estão chegando' ?></h2>
        <p class="muted"><?= $filtrando ? 'Tente outra busca ou veja tudo.' : 'Fale com a MS pelo WhatsApp para saber das novidades.' ?></p>
        <a class="btn" style="margin-top:14px" href="<?= $filtrando ? 'produtos.php' : 'https://wa.me/5531995262066' ?>"><?= $filtrando ? 'Ver tudo' : 'Chamar no WhatsApp' ?></a>
      </div>
    <?php else: ?>
      <ul class="shop">
        <?php foreach ($produtos as $produto):
          $demo = str_ends_with((string) $produto['categoria'], ' · DEMO');
          $cat = str_replace(' · DEMO', '', (string) $produto['categoria']);
          $nome = $demo ? preg_replace('/^CONCEITO\s*•\s*/u', '', (string) $produto['nome']) : (string) $produto['nome'];
        ?>
          <li class="product" data-product-id="<?= (int) $produto['id'] ?>">
            <div class="product__photo">
              <?php if ($produto['tem_imagem']): ?>
                <img loading="lazy" src="produto-imagem.php?id=<?= (int) $produto['id'] ?>" alt="<?= msEscape($nome) ?>">
              <?php else: ?>
                <div class="product__nophoto" aria-hidden="true"><i class="fa-solid fa-shirt"></i><span>Sem foto</span></div>
              <?php endif; ?>
              <?php if ($demo): ?><span class="badge badge--pendente product__tag">Conceito · sem estoque</span><?php endif; ?>
            </div>
            <div class="product__body">
              <span class="muted" style="font-size:.85rem"><?= msEscape($cat) ?> · <?= msEscape((string) $produto['tamanho']) ?></span>
              <h3><?= msEscape($nome) ?></h3>
              <p class="muted"><?= msEscape(mb_strimwidth((string) $produto['descricao'], 0, 110, '…')) ?></p>
              <div class="product__buy">
                <?php if ($demo): ?>
                  <span><small class="muted">Preço de referência</small><br><strong><?= msMoney((float) $produto['preco']) ?></strong></span>
                  <span class="btn btn--small" aria-disabled="true" style="opacity:.5;cursor:not-allowed">Em breve</span>
                <?php else: ?>
                  <span><strong><?= msMoney((float) $produto['preco']) ?></strong><?php if ($produto['bc_custo'] !== null && (int) $produto['bc_custo'] > 0): ?><br><a class="coin-note" href="barbercoins.php">ou <?= (int) $produto['bc_custo'] ?> BarberCoins</a><?php endif; ?></span>
                  <button class="btn btn--red btn--small add-to-cart" type="button" data-id="<?= (int) $produto['id'] ?>" data-name="<?= msEscape($nome) ?>" data-price="<?= number_format((float) $produto['preco'], 2, '.', '') ?>" data-stock="<?= (int) $produto['estoque'] ?>" aria-label="Adicionar <?= msEscape($nome) ?> à sacola">Adicionar</button>
                <?php endif; ?>
              </div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </div>
</main>

<div class="cart-backdrop" data-close-cart hidden></div>
<aside class="cart-drawer" id="sacola" role="dialog" aria-modal="true" aria-label="Sacola" aria-hidden="true">
  <div class="cart-head"><h2>Sua sacola</h2><button type="button" class="icon-btn cart-close" data-close-cart aria-label="Fechar sacola"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button></div>
  <div class="cart-items" data-cart-items><p class="muted">Sua sacola está vazia.</p></div>
  <div class="cart-bottom">
    <div class="cart-total cart-total--discount" data-cart-discount hidden>Cupom <strong></strong></div>
    <div class="cart-total">Total <strong data-cart-total>R$ 0,00</strong></div>
    <p class="muted" style="font-size:.88rem">O pedido depende de confirmação e estoque. Não há pagamento pelo site.</p>
    <form id="checkout-form">
      <input type="hidden" name="csrf_token" value="<?= msEscape(csrfToken()) ?>">
      <div class="field"><label for="comprador">Seu nome</label><input id="comprador" class="control" name="nome" required minlength="2" maxlength="120" autocomplete="name"></div>
      <div class="field"><label for="telefone-pedido">WhatsApp</label><input id="telefone-pedido" class="control" name="telefone" required maxlength="25" placeholder="(31) 99999-9999" inputmode="tel" autocomplete="tel"></div>
      <div class="field"><label for="obs-pedido">Observação <span class="muted">(opcional)</span></label><input id="obs-pedido" class="control" name="observacao" maxlength="600" placeholder="Cor, tamanho, retirada…"></div>
      <div class="field">
        <label for="cupom-pedido">Cupom <span class="muted">(opcional)</span></label>
        <div class="inline-field">
          <input id="cupom-pedido" class="control" name="cupom" maxlength="30" autocomplete="off" spellcheck="false">
          <button class="btn btn--small" type="button" data-coupon-check>Aplicar</button>
        </div>
        <p class="pay__msg" data-coupon-msg aria-live="polite"></p>
      </div>
      <p class="cart-feedback" role="status" aria-live="polite"></p>
      <button type="submit" class="btn btn--red btn--block cart-submit"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> Pedir pelo WhatsApp</button>
    </form>
  </div>
</aside>
<script src="js/store.js" defer></script>
<?php siteFooter(); ?>
