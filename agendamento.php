<?php

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/blocks.php';
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/site-layout.php';
require_once __DIR__ . '/config/loyalty.php';
require_once __DIR__ . '/config/booking-mail.php';

startSecureSession();
if (!isset($_SESSION['usuario']['id'])) {
    header('Location: login.php?erro=' . rawurlencode('Faça login para agendar.'));
    exit;
}

$servicos = require __DIR__ . '/config/services.php';
$tz = new DateTimeZone('America/Sao_Paulo');
$barbeiro = 'MS Barbearia';
$erro = trim((string) ($_GET['erro'] ?? ''));
$sucesso = trim((string) ($_GET['sucesso'] ?? ''));
$servicoSelecionado = trim((string) ($_GET['servico'] ?? ''));
if (!isset($servicos[$servicoSelecionado])) { $servicoSelecionado = ''; }

function h(string $value): string { return htmlspecialchars($value, ENT_QUOTES, 'UTF-8'); }
/** "10h" or "10h30": the minutes are part of the time. */
function msHora(DateTimeInterface $d): string { return $d->format((int) $d->format('i') === 0 ? 'H\h' : 'H\hi'); }

$pdo = getDBConnection();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireValidCsrf();
    $servico = trim((string) ($_POST['servico'] ?? ''));
    $data = trim((string) ($_POST['data'] ?? ''));
    $horario = trim((string) ($_POST['horario'] ?? ''));
    $date = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $data . ' ' . $horario, $tz);
    $formatoValido = $date && $date->format('Y-m-d H:i') === $data . ' ' . $horario;
    $hora = $formatoValido ? (int)$date->format('H') : -1;
    $minuto = $formatoValido ? (int)$date->format('i') : -1;
    $agora = new DateTimeImmutable('now', $tz);

    if (!isset($servicos[$servico])) {
        $erro = 'Selecione um serviço válido.';
    } elseif (!$formatoValido) {
        $erro = 'Selecione uma data e um horário válidos.';
    } elseif ($date <= $agora) {
        $erro = 'Escolha um horário futuro.';
    } else {
        $dataSql = $date->format('Y-m-d H:i:s');
        $uid = (int) $_SESSION['usuario']['id'];
        $precoVigente = (float) $servicos[$servico]['preco'];
        $codigoCupom = msCouponNormalize((string) ($_POST['cupom'] ?? ''));
        $pagarComCoins = isset($_POST['pagar_bc']);
        $custoCoins = $servicos[$servico]['bc_custo'] ?? null;
        try {
            $pdo->beginTransaction();
            // Serialize bookings of the same day, then re-check the time: opening hours,
            // blocks, and overlap with other bookings (each service has its own duration).
            $pdo->prepare('INSERT INTO ms_dia_lock (data, v) VALUES (?, 1) ON DUPLICATE KEY UPDATE v = v + 1')->execute([$data]);
            $estadoHorario = null;
            foreach (msHorariosDoDia($pdo, $data, $servico, $agora, $tz) as $h) {
                if ($h['horario'] === $horario) { $estadoHorario = $h['estado']; break; }
            }
            if ($estadoHorario === null) {
                throw new DomainException('Selecione uma data e um horário válidos.');
            } elseif ($estadoHorario === 'fechado') {
                throw new DomainException('A barbearia não atende nesse horário. Escolha outro.');
            } elseif ($estadoHorario === 'ocupado') {
                throw new DomainException('Esse horário acabou de ser reservado ou não cabe antes do próximo cliente. Escolha outro.');
            } elseif ($estadoHorario === 'passou') {
                throw new DomainException('Escolha um horário futuro.');
            }
            $cupomId = null;
            $desconto = 0.0;
            $bcPago = 0;
            if ($pagarComCoins) {
                if ($codigoCupom !== '') {
                    throw new DomainException('Use o cupom ou as BarberCoins, os dois juntos não dá.');
                }
                if ($custoCoins === null || $custoCoins <= 0) {
                    throw new DomainException('Esse serviço não pode ser trocado por BarberCoins.');
                }
                msCoinsLock($pdo, $uid);
                if (msCoinsBalance($pdo, $uid) < $custoCoins) {
                    throw new DomainException('Você ainda não tem BarberCoins suficientes para esse serviço.');
                }
                $bcPago = (int) $custoCoins;
            } elseif ($codigoCupom !== '') {
                $res = msCouponApply($pdo, $codigoCupom, 'servicos', $precoVigente, ['usuario_id' => $uid], true);
                if (!$res['ok']) {
                    throw new DomainException($res['erro']);
                }
                $cupomId = (int) $res['cupom']['id'];
                $desconto = (float) $res['desconto'];
            }
            $precoFinal = $bcPago > 0 ? 0.0 : round($precoVigente - $desconto, 2);

            $livre = $pdo->prepare("SELECT id FROM agendamentos WHERE barbeiro=? AND data_agendamento=? AND status='cancelado' LIMIT 1 FOR UPDATE");
            $livre->execute([$barbeiro, $dataSql]);
            $reaproveitar = $livre->fetchColumn();
            if ($reaproveitar !== false) {
                $agendamentoId = (int) $reaproveitar;
                msCoinsUndoBooking($pdo, $agendamentoId);
                $upd = $pdo->prepare("UPDATE agendamentos SET usuario_id=?, servico=?, preco_cobrado=?, cupom_id=?, desconto=?, bc_pago=?, status='pendente', comparecimento='aguardando', compareceu_em=NULL, observacoes=NULL, lembrete_em=NULL, email_lembrete_em=NULL WHERE id=?");
                $upd->execute([$uid, $servico, $precoFinal, $cupomId, $desconto, $bcPago, $agendamentoId]);
            } else {
                $ins = $pdo->prepare("INSERT INTO agendamentos (usuario_id, servico, barbeiro, data_agendamento, preco_cobrado, cupom_id, desconto, bc_pago, status, comparecimento) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pendente', 'aguardando')");
                $ins->execute([$uid, $servico, $barbeiro, $dataSql, $precoFinal, $cupomId, $desconto, $bcPago]);
                $agendamentoId = (int) $pdo->lastInsertId();
            }
            if ($bcPago > 0) {
                msCoinsAdd($pdo, $uid, -$bcPago, 'agendamento', $agendamentoId, $servico . ' em ' . $date->format('d/m') . ' às ' . msHora($date));
            }
            if ($date <= $agora->modify('+' . MS_LEMBRETE_HORAS . ' hours')) {
                // Booked for the next 24 hours: this e-mail already works as the reminder.
                $pdo->prepare('UPDATE agendamentos SET email_lembrete_em = UTC_TIMESTAMP() WHERE id = ?')->execute([$agendamentoId]);
            }
            $pdo->commit();
            msBookingNotify($pdo, $agendamentoId, 'recebido');
            $msg = 'Horário reservado. Aguarde a confirmação da barbearia.';
            if ($bcPago > 0) { $msg .= ' Você usou ' . msCoins($bcPago) . '.'; }
            elseif ($desconto > 0) { $msg .= ' Cupom aplicado: R$ ' . number_format($desconto, 2, ',', '.') . ' de desconto.'; }
            header('Location: agendamento.php?sucesso=' . rawurlencode($msg));
            exit;
        } catch (DomainException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $erro = $e->getMessage();
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            $mysqlCode = (int)($e->errorInfo[1] ?? 0);
            if ($e->getCode() === '23000' || $mysqlCode === 1062) {
                $erro = 'Esse horário acabou de ser reservado. Escolha outro.';
            } else {
                error_log('Falha ao criar agendamento: ' . $e->getMessage());
                $erro = 'Não foi possível concluir o agendamento agora.';
            }
        }
    }
}

$stmt = $pdo->prepare("SELECT id, servico, barbeiro, data_agendamento, preco_cobrado, desconto, bc_pago, status, comparecimento FROM agendamentos WHERE usuario_id=? AND data_agendamento>=NOW() AND status<>'cancelado' ORDER BY data_agendamento ASC LIMIT 20");
$stmt->execute([(int)$_SESSION['usuario']['id']]);
$meusAgendamentos = $stmt->fetchAll();
$proximo = $meusAgendamentos[0] ?? null;
$saldoCoins = msCoinsBalance($pdo, (int) $_SESSION['usuario']['id']);
?>
<?php
$statusLabel = ['pendente' => 'Aguardando confirmação', 'confirmado' => 'Confirmado'];
$hoje = (new DateTimeImmutable('today', $tz))->format('Y-m-d');
siteHead('Minha agenda | MS Barbearia', '', false);
siteHeader('agenda');
?>
<main class="page">
  <div class="wrap">
    <div class="page__head">
      <h1>Olá, <?= h(explode(' ', (string) $_SESSION['usuario']['nome'])[0]) ?>.</h1>
      <p><?= $proximo ? 'Seu próximo horário é ' . h((new DateTimeImmutable((string) $proximo['data_agendamento']))->format('d/m') . ' às ' . msHora(new DateTimeImmutable((string) $proximo['data_agendamento']))) . '. Quer marcar outro?' : 'Escolha o serviço, o dia e o horário.' ?></p>
    </div>

    <?php if ($erro !== ''): ?><div class="alert alert--err" role="alert"><?= h($erro) ?></div><?php endif; ?>
    <?php if ($sucesso !== ''): ?><div class="alert alert--ok" role="status"><?= h($sucesso) ?></div><?php endif; ?>

    <div class="booking">
      <section class="panel" aria-labelledby="t-reservar">
        <h2 id="t-reservar">Reservar horário</h2>
        <form method="POST" data-booking>
          <?= csrfField() ?>
          <fieldset>
            <legend>Serviço</legend>
            <div class="service-pick" style="margin-top:8px">
              <?php foreach ($servicos as $nome => $dados): ?>
                <label>
                  <input type="radio" name="servico" value="<?= h($nome) ?>" data-preco="<?= h(number_format((float) $dados['preco'], 2, '.', '')) ?>" data-bc-custo="<?= isset($dados['bc_custo']) && $dados['bc_custo'] > 0 ? (int) $dados['bc_custo'] : '' ?>" <?= $servicoSelecionado === $nome ? 'checked' : '' ?> required>
                  <span><strong><?= h($nome) ?></strong><small>R$ <?= number_format((float) $dados['preco'], 2, ',', '.') ?> · <?= (int) $dados['duracao'] ?> min</small><?php if (($dados['bc_ganho'] ?? 0) > 0): ?><small class="coin-note">Rende <?= (int) $dados['bc_ganho'] ?> BC</small><?php endif; ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <div class="field">
            <label for="data">Dia</label>
            <input class="control" type="date" id="data" name="data" min="<?= h($hoje) ?>" required>
          </div>
          <fieldset>
            <legend>Horário</legend>
            <div data-slots aria-live="polite" style="margin-top:8px"><p class="muted">Escolha o dia para ver os horários.</p></div>
          </fieldset>
          <div class="pay" data-pay data-saldo="<?= (int) $saldoCoins ?>">
            <div class="field">
              <label for="cupom">Cupom de desconto <span class="muted">(opcional)</span></label>
              <div class="inline-field">
                <input class="control" id="cupom" name="cupom" maxlength="30" autocomplete="off" spellcheck="false" placeholder="EX.: PRIMEIROCORTE" value="<?= h(msCouponNormalize((string) ($_POST['cupom'] ?? ''))) ?>">
                <button class="btn btn--small" type="button" data-coupon-check="servicos">Aplicar</button>
              </div>
              <p class="pay__msg" data-coupon-msg aria-live="polite"></p>
            </div>
            <label class="coin-pay" data-coin-pay hidden>
              <input type="checkbox" name="pagar_bc" value="1">
              <span>Pagar com BarberCoins: <strong data-coin-cost></strong> <small class="muted">(você tem <?= h(msCoins($saldoCoins)) ?>)</small></span>
            </label>
            <p class="pay__total">Total: <strong data-total>—</strong></p>
          </div>
          <button class="btn btn--red btn--block" type="submit">Confirmar reserva</button>
          <p class="muted" style="margin-top:10px;font-size:.9rem">A barbearia confirma a reserva depois. Você acompanha o status aqui.</p>
        </form>
      </section>

      <aside class="panel" aria-labelledby="t-proximos">
        <a class="coin-card" href="barbercoins.php">
          <span class="coin-card__icon" aria-hidden="true">BC</span>
          <span><small>Suas BarberCoins</small><strong><?= number_format($saldoCoins, 0, ',', '.') ?></strong></span>
          <span class="coin-card__go">Ver e trocar</span>
        </a>
        <h2 id="t-proximos">Próximos horários</h2>
        <?php if (!$meusAgendamentos): ?>
          <p class="muted">Nenhum horário marcado ainda.</p>
        <?php else: ?>
          <ul class="visits">
            <?php foreach ($meusAgendamentos as $item): $quando = new DateTimeImmutable((string) $item['data_agendamento']); ?>
              <li class="visit">
                <div class="visit__head">
                  <div>
                    <strong><?= h((string) $item['servico']) ?></strong>
                    <span class="muted"><?= h($quando->format('d/m')) ?> às <?= h(msHora($quando)) ?> · <?= (int) $item['bc_pago'] > 0 ? h(msCoins((int) $item['bc_pago'])) : 'R$ ' . number_format((float) $item['preco_cobrado'], 2, ',', '.') . ((float) $item['desconto'] > 0 ? ' com cupom' : '') ?></span>
                  </div>
                  <span class="badge badge--<?= h((string) $item['status']) ?>"><?= h($statusLabel[(string) $item['status']] ?? (string) $item['status']) ?></span>
                </div>
                <form action="cancelar_agendamento.php" method="POST" onsubmit="return confirm('Cancelar este horário?')">
                  <?= csrfField() ?>
                  <input type="hidden" name="id" value="<?= (int) $item['id'] ?>">
                  <button class="btn btn--small btn--danger" type="submit">Cancelar</button>
                </form>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
        <form action="logout.php" method="POST" style="margin-top:18px">
          <?= csrfField() ?>
          <button class="btn btn--small" type="submit">Sair da conta</button>
        </form>
      </aside>
    </div>
  </div>
</main>
<?php siteFooter(); ?>
