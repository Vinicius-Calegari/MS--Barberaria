<?php
declare(strict_types=1);
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/commerce.php';
require_once __DIR__ . '/config/site-layout.php';
startSecureSession();
$servicos = require __DIR__ . '/config/services.php';
$logado = siteLoggedIn();
$agendar = $logado ? 'agendamento.php' : 'login.php';

$cfg = msConfig();
[$foto1, $alt1] = msFoto('hero_1');
[$foto2, $alt2] = msFoto('hero_2');
[$foto3, $alt3] = msFoto('hero_3');
siteHead(
    'MS Barbearia · Corte e barba em ' . msCidadeUf(),
    'MS Barbearia em ' . msCidadeUf() . '. Veja os horários livres de hoje, os serviços e os preços, e agende online.'
);
siteHeader();
?>
<main>
  <section class="hero">
    <div class="wrap hero__grid">
      <div>
        <h1>Corte, barba e cor do seu jeito.</h1>
        <p class="hero__lead">Hora marcada, de <?= msEscape(msDiasTexto()) ?>, das <?= msEscape(msHorarioTexto()) ?>, na <?= msEscape($cfg['endereco']) ?>, em <?= msEscape($cfg['cidade']) ?>.</p>

        <div class="hero__cta" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:22px">
          <a class="btn btn--red" href="<?= siteE($agendar) ?>">Marcar horário</a>
          <a class="btn" href="<?= msEscape(msWhatsappLink()) ?>" target="_blank" rel="noopener"><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> Chamar no WhatsApp</a>
        </div>

        <div class="today" data-today data-target="<?= siteE($agendar) ?>" aria-live="polite">
          <div class="today__title"><h2 data-today-title>Consultando os horários…</h2><span data-today-when></span></div>
          <div class="slots"></div>
          <p class="today__note">Toque num horário para reservar<?= $logado ? '' : '. Você entra ou cria a conta antes de confirmar' ?>. <a class="today__more" href="<?= siteE($agendar) ?>" data-today-more hidden>Ver todos os horários</a></p>
        </div>
      </div>

      <div class="mosaic">
        <img src="<?= msEscape($foto1) ?>" alt="<?= msEscape($alt1) ?>" width="800" height="1000">
        <img src="<?= msEscape($foto2) ?>" alt="<?= msEscape($alt2) ?>" loading="lazy">
        <img src="<?= msEscape($foto3) ?>" alt="<?= msEscape($alt3) ?>" loading="lazy">
      </div>
    </div>
  </section>

  <section class="section" id="servicos">
    <div class="wrap">
      <div class="section__head">
        <h2>Serviços e preços</h2>
        <p>O valor que aparece aqui é o que você paga. Ele fica registrado na sua reserva, mesmo que o preço mude depois.</p>
      </div>
      <ul class="services">
        <?php foreach ($servicos as $nome => $item): ?>
        <li class="service">
          <img src="<?= msEscape($item['imagem']) ?>" alt="" loading="lazy" width="88" height="88">
          <div>
            <h3><?= msEscape($nome) ?></h3>
            <p><?= msEscape($item['descricao']) ?></p>
          </div>
          <div class="service__meta">
            <span class="service__price"><?= msMoney((float) $item['preco']) ?></span>
            <span class="service__time"><?= (int) $item['duracao'] ?> min<?php if (($item['bc_ganho'] ?? 0) > 0): ?> · <span class="coin-note" style="font-size:inherit">+<?= (int) $item['bc_ganho'] ?> BC</span><?php endif; ?></span>
          </div>
          <a class="btn btn--small" href="<?= $logado ? 'agendamento.php?servico=' . rawurlencode($nome) : 'login.php' ?>" aria-label="Agendar <?= msEscape($nome) ?>">Agendar</a>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </section>

  <section class="section" aria-labelledby="t-coins">
    <div class="wrap">
      <div class="coins-band">
        <span class="coin" aria-hidden="true">BC</span>
        <div>
          <h2 id="t-coins">Cada serviço rende BarberCoins</h2>
          <p>Veio, cortou, ganhou moedas. Junte e troque por um corte ou por produtos da loja.</p>
        </div>
        <a class="btn" href="barbercoins.php">Como funciona</a>
      </div>
    </div>
  </section>

  <section class="section">
    <div class="wrap store-teaser">
      <div>
        <h2>Loja MS</h2>
        <p>Bonés, camisetas e moletons com a marca. Por enquanto a vitrine mostra peças conceito, sem estoque; quando chegarem peças de verdade, o pedido vai direto pelo WhatsApp.</p>
      </div>
      <a class="btn" href="produtos.php">Ver a loja</a>
    </div>
  </section>

  <section class="section" id="contato">
    <div class="wrap">
      <div class="section__head"><h2>Como chegar e falar com a gente</h2></div>
      <div class="contact">
        <a class="contact__wa" href="<?= msEscape(msWhatsappLink()) ?>" target="_blank" rel="noopener">
          <h3><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> WhatsApp</h3>
          <p><?= msEscape(msWhatsappFormatado()) ?></p>
        </a>
        <div>
          <h3><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Endereço</h3>
          <p><?= msEscape($cfg['endereco']) ?><?= $cfg['bairro'] !== '' ? ' · ' . msEscape($cfg['bairro']) : '' ?><br><?= msEscape($cfg['cidade']) ?>, <?= msEscape(MS_UFS[$cfg['uf']] ?? $cfg['uf']) ?><?= $cfg['cep'] !== '' ? '<br>CEP ' . msEscape($cfg['cep']) : '' ?></p>
          <a class="link" href="<?= msEscape(msMapaLink()) ?>" target="_blank" rel="noopener">Abrir no mapa</a>
        </div>
        <div>
          <h3><i class="fa-regular fa-clock" aria-hidden="true"></i> Horário</h3>
          <p><?= msEscape(ucfirst(msDiasTexto())) ?><br><?= msEscape(msHorarioTexto()) ?></p>
        </div>
      </div>
      <iframe class="map" title="Mapa: <?= msEscape(msEnderecoLinha()) ?>" src="<?= msEscape(msMapaEmbed()) ?>" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
    </div>
  </section>
</main>
<?php siteFooter(); ?>
