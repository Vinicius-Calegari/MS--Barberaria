<?php

declare(strict_types=1);

/*
 * Coupons and BarberCoins.
 *
 * BarberCoins are loyalty points kept in this site's database (not a
 * blockchain token). A client's balance is the sum of their rows in
 * ms_barbercoins_mov. Row origins:
 *   atendimento  (+) earned when the admin marks the client as attended; ref = booking id
 *   agendamento  (-) a booking paid with coins; ref = booking id
 *   resgate      (-) a product redeemed with coins; ref = redemption id
 *   ajuste       (+/-) manual change by the admin; no ref
 * Undoing something deletes its row, so the balance always matches reality.
 */

function msCoinsBalance(PDO $pdo, int $usuarioId): int
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(quantidade), 0) FROM ms_barbercoins_mov WHERE usuario_id = ?');
    $st->execute([$usuarioId]);
    return (int) $st->fetchColumn();
}

/** Serialises coin operations for one client. Call inside a transaction. */
function msCoinsLock(PDO $pdo, int $usuarioId): void
{
    $st = $pdo->prepare('SELECT id FROM usuarios WHERE id = ? FOR UPDATE');
    $st->execute([$usuarioId]);
}

function msCoinsAdd(PDO $pdo, int $usuarioId, int $quantidade, string $origem, ?int $refId, string $descricao): void
{
    $st = $pdo->prepare('INSERT IGNORE INTO ms_barbercoins_mov (usuario_id, quantidade, origem, ref_id, descricao) VALUES (?, ?, ?, ?, ?)');
    $st->execute([$usuarioId, $quantidade, $origem, $refId, mb_substr($descricao, 0, 160)]);
}

function msCoinsRemove(PDO $pdo, string $origem, int $refId): void
{
    $st = $pdo->prepare('DELETE FROM ms_barbercoins_mov WHERE origem = ? AND ref_id = ?');
    $st->execute([$origem, $refId]);
}

/** Undo the coins tied to a booking: refund a coin payment and drop an earning. */
function msCoinsUndoBooking(PDO $pdo, int $agendamentoId): void
{
    msCoinsRemove($pdo, 'agendamento', $agendamentoId);
    msCoinsRemove($pdo, 'atendimento', $agendamentoId);
}

function msCoins(int $n): string
{
    return number_format($n, 0, ',', '.') . ' ' . (abs($n) === 1 ? 'BarberCoin' : 'BarberCoins');
}

/* ---------- coupons ---------- */

function msCouponNormalize(string $codigo): string
{
    return strtoupper(preg_replace('/\s+/', '', $codigo) ?? '');
}

function msCouponValidCode(string $codigo): bool
{
    return (bool) preg_match('/^[A-Z0-9_-]{3,30}$/', $codigo);
}

function msCouponLabel(array $cupom): string
{
    $v = (float) $cupom['valor'];
    return $cupom['tipo'] === 'percentual'
        ? rtrim(rtrim(number_format($v, 2, ',', ''), '0'), ',') . '% de desconto'
        : 'R$ ' . number_format($v, 2, ',', '.') . ' de desconto';
}

function msCouponUses(PDO $pdo, int $cupomId): int
{
    $st = $pdo->prepare("SELECT (SELECT COUNT(*) FROM agendamentos WHERE cupom_id = ? AND status <> 'cancelado') + (SELECT COUNT(*) FROM ms_pedidos WHERE cupom_id = ? AND status <> 'cancelado')");
    $st->execute([$cupomId, $cupomId]);
    return (int) $st->fetchColumn();
}

/**
 * Checks a coupon for a purchase and works out the discount.
 * $escopo is 'servicos' or 'loja'. $cliente identifies the buyer for
 * once-per-client coupons: ['usuario_id' => int] or ['telefone' => digits].
 * Returns ['ok' => true, 'cupom' => row, 'desconto' => float] or ['ok' => false, 'erro' => message].
 * Pass $lock = true inside the transaction that will save the purchase.
 */
function msCouponApply(PDO $pdo, string $codigo, string $escopo, float $valor, array $cliente = [], bool $lock = false): array
{
    $codigo = msCouponNormalize($codigo);
    if (!msCouponValidCode($codigo)) {
        return ['ok' => false, 'erro' => 'Cupom inválido.'];
    }
    $st = $pdo->prepare('SELECT * FROM ms_cupons WHERE codigo = ? LIMIT 1' . ($lock ? ' FOR UPDATE' : ''));
    $st->execute([$codigo]);
    $cupom = $st->fetch();
    if (!$cupom || !(int) $cupom['ativo']) {
        return ['ok' => false, 'erro' => 'Esse cupom não existe ou foi desativado.'];
    }
    $hoje = (new DateTimeImmutable('today', new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
    if ($cupom['valido_ate'] !== null && (string) $cupom['valido_ate'] < $hoje) {
        return ['ok' => false, 'erro' => 'Esse cupom venceu.'];
    }
    if ($cupom['aplica_em'] !== 'tudo' && $cupom['aplica_em'] !== $escopo) {
        return ['ok' => false, 'erro' => $cupom['aplica_em'] === 'loja' ? 'Esse cupom vale só na loja.' : 'Esse cupom vale só para serviços.'];
    }
    $id = (int) $cupom['id'];
    if ($cupom['usos_max'] !== null && msCouponUses($pdo, $id) >= (int) $cupom['usos_max']) {
        return ['ok' => false, 'erro' => 'Esse cupom já foi usado o máximo de vezes.'];
    }
    if ((int) $cupom['por_cliente']) {
        $usado = 0;
        if (isset($cliente['usuario_id'])) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM agendamentos WHERE cupom_id = ? AND usuario_id = ? AND status <> 'cancelado'");
            $q->execute([$id, (int) $cliente['usuario_id']]);
            $usado = (int) $q->fetchColumn();
        } elseif (isset($cliente['telefone'])) {
            $q = $pdo->prepare("SELECT COUNT(*) FROM ms_pedidos WHERE cupom_id = ? AND telefone = ? AND status <> 'cancelado'");
            $q->execute([$id, (string) $cliente['telefone']]);
            $usado = (int) $q->fetchColumn();
        }
        if ($usado > 0) {
            return ['ok' => false, 'erro' => 'Você já usou esse cupom.'];
        }
    }
    $desconto = $cupom['tipo'] === 'percentual'
        ? round($valor * (float) $cupom['valor'] / 100, 2)
        : (float) $cupom['valor'];
    $desconto = max(0.0, min($desconto, $valor));
    return ['ok' => true, 'cupom' => $cupom, 'desconto' => $desconto];
}
