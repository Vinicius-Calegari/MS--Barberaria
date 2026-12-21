<?php

declare(strict_types=1);

require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/blocks.php';
require_once __DIR__ . '/../config/loyalty.php';
require_once __DIR__ . '/../config/booking-mail.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Método não permitido.');
}

requireValidCsrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$acao = (string) ($_POST['acao'] ?? '');

if (!$id) {
    header('Location: index.php?erro=' . rawurlencode('Agendamento inválido.'));
    exit;
}

try {
    $pdo = getDBConnection();

    if (in_array($acao, ['compareceu', 'faltou', 'limpar_comparecimento'], true)) {
        $consulta = $pdo->prepare('SELECT data_agendamento, status FROM agendamentos WHERE id = ? LIMIT 1');
        $consulta->execute([$id]);
        $agendamento = $consulta->fetch();
        if (!$agendamento) {
            header('Location: index.php?erro=' . rawurlencode('Agendamento não encontrado.'));
            exit;
        }

        if ($acao !== 'limpar_comparecimento') {
            if ((string) $agendamento['status'] === 'cancelado') {
                header('Location: index.php?erro=' . rawurlencode('Agendamento cancelado não pode registrar comparecimento.'));
                exit;
            }
            $tz = new DateTimeZone('America/Sao_Paulo');
            $horario = new DateTimeImmutable((string) $agendamento['data_agendamento'], $tz);
            $agora = new DateTimeImmutable('now', $tz);
            if ($horario > $agora) {
                header('Location: index.php?erro=' . rawurlencode('O comparecimento só pode ser registrado após o horário marcado.'));
                exit;
            }
        }

        $pdo->beginTransaction();
        if ($acao === 'compareceu') {
            $stmt = $pdo->prepare("UPDATE agendamentos SET status='confirmado', comparecimento='compareceu', compareceu_em=NOW() WHERE id=?");
            $mensagem = 'Presença registrada com sucesso.';
        } elseif ($acao === 'faltou') {
            $stmt = $pdo->prepare("UPDATE agendamentos SET status='confirmado', comparecimento='faltou', compareceu_em=NULL WHERE id=?");
            $mensagem = 'Falta registrada com sucesso.';
        } else {
            $stmt = $pdo->prepare("UPDATE agendamentos SET comparecimento='aguardando', compareceu_em=NULL WHERE id=?");
            $mensagem = 'Registro de comparecimento removido.';
        }
        $stmt->execute([$id]);
        // BarberCoins are earned when the client actually came, except on a service paid with coins.
        msCoinsRemove($pdo, 'atendimento', (int) $id);
        if ($acao === 'compareceu') {
            $info = $pdo->prepare('SELECT a.usuario_id, a.servico, a.bc_pago, a.data_agendamento, COALESCE(s.bc_ganho, 0) bc_ganho FROM agendamentos a LEFT JOIN servicos s ON s.nome = a.servico WHERE a.id = ?');
            $info->execute([$id]);
            $ag = $info->fetch();
            if ($ag && (int) $ag['bc_pago'] === 0 && (int) $ag['bc_ganho'] > 0) {
                msCoinsAdd($pdo, (int) $ag['usuario_id'], (int) $ag['bc_ganho'], 'atendimento', (int) $id, (string) $ag['servico'] . ' em ' . date('d/m', strtotime((string) $ag['data_agendamento'])));
                $mensagem .= ' O cliente ganhou ' . msCoins((int) $ag['bc_ganho']) . '.';
            }
        }
        $pdo->commit();
        header('Location: index.php?sucesso=' . rawurlencode($mensagem));
        exit;
    }

    $permitidas = [
        'confirmar' => 'confirmado',
        'cancelar' => 'cancelado',
        'reabrir' => 'pendente',
    ];

    if (!isset($permitidas[$acao])) {
        header('Location: index.php?erro=' . rawurlencode('Ação inválida.'));
        exit;
    }

    $pdo->beginTransaction();
    $atual = $pdo->prepare('SELECT usuario_id, servico, status, bc_pago, data_agendamento FROM agendamentos WHERE id = ? FOR UPDATE');
    $atual->execute([$id]);
    $ag = $atual->fetch();
    if (!$ag) {
        $pdo->rollBack();
        header('Location: index.php?erro=' . rawurlencode('Agendamento não encontrado.'));
        exit;
    }
    if ($acao === 'reabrir' && $ag['status'] === 'cancelado') {
        // The time may have been taken by someone else (or overlap a longer service) since the cancel.
        $quando = new DateTimeImmutable((string) $ag['data_agendamento']);
        $ini = (int) $quando->format('G') * 60 + (int) $quando->format('i');
        $fim = $ini + msDuracaoServico($pdo, (string) $ag['servico']);
        if (msSobrepoe($ini, $fim, msReservasDoDia($pdo, $quando->format('Y-m-d'), (int) $id))) {
            $pdo->rollBack();
            header('Location: index.php?erro=' . rawurlencode('Esse horário já foi ocupado por outro cliente, então não dá para reabrir.'));
            exit;
        }
    }
    $mensagem = 'Agendamento atualizado.';
    if ($acao === 'cancelar') {
        // Refund coins paid and drop coins earned for this booking.
        msCoinsUndoBooking($pdo, (int) $id);
        if ((int) $ag['bc_pago'] > 0) { $mensagem .= ' ' . msCoins((int) $ag['bc_pago']) . ' devolvidas ao cliente.'; }
    } elseif ($ag['status'] === 'cancelado' && (int) $ag['bc_pago'] > 0) {
        // Reopening a booking that was paid with coins charges them again.
        $uid = (int) $ag['usuario_id'];
        msCoinsLock($pdo, $uid);
        if (msCoinsBalance($pdo, $uid) < (int) $ag['bc_pago']) {
            $pdo->rollBack();
            header('Location: index.php?erro=' . rawurlencode('O cliente não tem mais BarberCoins suficientes para reabrir esse horário.'));
            exit;
        }
        msCoinsAdd($pdo, $uid, -(int) $ag['bc_pago'], 'agendamento', (int) $id, (string) $ag['servico'] . ' (reaberto)');
    }
    $stmt = $pdo->prepare("UPDATE agendamentos SET status=?, comparecimento=IF(?='cancelado','aguardando',comparecimento), compareceu_em=IF(?='cancelado',NULL,compareceu_em) WHERE id=?");
    $stmt->execute([$permitidas[$acao], $permitidas[$acao], $permitidas[$acao], $id]);
    $pdo->commit();
    // Tell the client, only when the status really changed (msBookingNotify skips past times).
    $tipoEmail = ['confirmar' => 'confirmado', 'cancelar' => 'cancelado'][$acao] ?? null;
    if ($tipoEmail !== null && $ag['status'] !== $permitidas[$acao] && msBookingNotify($pdo, (int) $id, $tipoEmail)) {
        $mensagem .= ' O cliente recebeu um e-mail.';
    }
    header('Location: index.php?sucesso=' . rawurlencode($mensagem));
    exit;
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) { $pdo->rollBack(); }
    error_log('Falha administrativa no agendamento: ' . $e->getMessage());
    header('Location: index.php?erro=' . rawurlencode('Não foi possível atualizar o agendamento.'));
    exit;
}
