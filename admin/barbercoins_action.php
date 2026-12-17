<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/commerce.php';
require_once __DIR__ . '/../config/loyalty.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
requireValidCsrf();

$acao = (string) ($_POST['acao'] ?? '');
$volta = 'barbercoins.php';

/** '' -> null, otherwise a whole number in range, or false when invalid. */
function bcNumero(mixed $v, int $min, int $max): int|null|false
{
    $v = is_scalar($v) ? trim((string) $v) : '';
    if ($v === '') return null;
    $n = filter_var($v, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
    return $n === false ? false : (int) $n;
}

try {
    $pdo = getDBConnection();

    if ($acao === 'servicos') {
        $nomes = (array) ($_POST['nome'] ?? []);
        $ganhos = (array) ($_POST['ganho'] ?? []);
        $custos = (array) ($_POST['custo'] ?? []);
        $st = $pdo->prepare('UPDATE servicos SET bc_ganho = ?, bc_custo = ? WHERE nome = ?');
        $pdo->beginTransaction();
        foreach ($nomes as $i => $nome) {
            $ganho = bcNumero($ganhos[$i] ?? '', 0, 100000);
            $custo = bcNumero($custos[$i] ?? '', 1, 1000000);
            if ($ganho === false || $custo === false || !is_string($nome)) {
                $pdo->rollBack();
                msRedirect($volta, 'erro', 'Use números inteiros: "rende" a partir de 0 e "custa" a partir de 1.');
            }
            $st->execute([$ganho ?? 0, $custo, $nome]);
        }
        $pdo->commit();
        msRedirect($volta, 'sucesso', 'Valores dos serviços salvos. Valem a partir de agora.');
    }

    if ($acao === 'produtos') {
        $ids = (array) ($_POST['id'] ?? []);
        $custos = (array) ($_POST['custo'] ?? []);
        $st = $pdo->prepare("UPDATE ms_produtos SET bc_custo = ? WHERE id = ? AND categoria NOT LIKE '% · DEMO'");
        $pdo->beginTransaction();
        foreach ($ids as $i => $id) {
            $id = filter_var($id, FILTER_VALIDATE_INT);
            $custo = bcNumero($custos[$i] ?? '', 1, 1000000);
            if (!$id || $custo === false) {
                $pdo->rollBack();
                msRedirect($volta, 'erro', 'O custo em moedas precisa ser um número inteiro a partir de 1.');
            }
            $st->execute([$custo, $id]);
        }
        $pdo->commit();
        msRedirect($volta, 'sucesso', 'Preços em moedas dos produtos salvos.');
    }

    if ($acao === 'ajustar') {
        $uid = filter_input(INPUT_POST, 'usuario_id', FILTER_VALIDATE_INT);
        $qtd = bcNumero($_POST['quantidade'] ?? '', -100000, 100000);
        $motivo = trim((string) ($_POST['motivo'] ?? ''));
        if (!$uid || !$qtd || mb_strlen($motivo) < 2) {
            msRedirect($volta, 'erro', 'Informe a quantidade (diferente de zero) e o motivo do ajuste.');
        }
        $pdo->beginTransaction();
        msCoinsLock($pdo, (int) $uid);
        if ($qtd < 0 && msCoinsBalance($pdo, (int) $uid) + $qtd < 0) {
            $pdo->rollBack();
            msRedirect($volta, 'erro', 'O saldo do cliente não pode ficar negativo.');
        }
        msCoinsAdd($pdo, (int) $uid, $qtd, 'ajuste', null, 'Ajuste da barbearia: ' . mb_substr($motivo, 0, 120));
        $pdo->commit();
        msRedirect($volta, 'sucesso', ($qtd > 0 ? 'Adicionadas ' : 'Retiradas ') . msCoins(abs($qtd)) . '.');
    }

    if ($acao === 'entregar' || $acao === 'cancelar_resgate') {
        $id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
        if (!$id) msRedirect($volta, 'erro', 'Troca inválida.');
        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT id, produto_id FROM ms_barbercoins_resgates WHERE id = ? AND status = 'pendente' FOR UPDATE");
        $st->execute([$id]);
        $r = $st->fetch();
        if (!$r) {
            $pdo->rollBack();
            msRedirect($volta, 'erro', 'Essa troca já foi atualizada. Recarregue a página.');
        }
        if ($acao === 'entregar') {
            $pdo->prepare("UPDATE ms_barbercoins_resgates SET status = 'entregue', finalizado_em = NOW() WHERE id = ?")->execute([$id]);
            $msg = 'Troca #' . $id . ' marcada como entregue.';
        } else {
            $pdo->prepare("UPDATE ms_barbercoins_resgates SET status = 'cancelado', finalizado_em = NOW() WHERE id = ?")->execute([$id]);
            $pdo->prepare('UPDATE ms_produtos SET estoque = estoque + 1 WHERE id = ?')->execute([(int) $r['produto_id']]);
            msCoinsRemove($pdo, 'resgate', (int) $id);
            $msg = 'Troca #' . $id . ' cancelada. Moedas devolvidas e peça de volta ao estoque.';
        }
        $pdo->commit();
        msRedirect($volta, 'sucesso', $msg);
    }

    msRedirect($volta, 'erro', 'Ação inválida.');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro BarberCoins admin: ' . $e->getMessage());
    msRedirect($volta, 'erro', 'Não foi possível salvar. Tente de novo.');
}
