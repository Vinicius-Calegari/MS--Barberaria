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
$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

try {
    $pdo = getDBConnection();

    if ($acao === 'apagar') {
        if (!$id) msRedirect('cupons.php', 'erro', 'Cupom inválido.');
        if (msCouponUses($pdo, (int) $id) > 0) msRedirect('cupons.php', 'erro', 'Esse cupom já foi usado. Desative em vez de apagar.');
        $pdo->prepare('DELETE FROM ms_cupons WHERE id = ?')->execute([$id]);
        msRedirect('cupons.php', 'sucesso', 'Cupom apagado.');
    }

    if (!in_array($acao, ['criar', 'editar'], true)) msRedirect('cupons.php', 'erro', 'Ação inválida.');

    $tipo = (string) ($_POST['tipo'] ?? '');
    $aplica = (string) ($_POST['aplica_em'] ?? '');
    $valor = msValidatedMoney($_POST['valor'] ?? null);
    $validade = trim((string) ($_POST['valido_ate'] ?? ''));
    $usosRaw = trim((string) ($_POST['usos_max'] ?? ''));
    $usosMax = $usosRaw === '' ? null : filter_var($usosRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100000]]);
    $porCliente = isset($_POST['por_cliente']) ? 1 : 0;
    $ativo = isset($_POST['ativo']) ? 1 : 0;

    if (!in_array($tipo, ['percentual', 'valor'], true) || !in_array($aplica, ['tudo', 'servicos', 'loja'], true)) {
        msRedirect('cupons.php', 'erro', 'Escolha o tipo de desconto e onde ele vale.');
    }
    if ($valor === null || (float) $valor <= 0 || ($tipo === 'percentual' && (float) $valor > 100)) {
        msRedirect('cupons.php', 'erro', $tipo === 'percentual' ? 'A porcentagem precisa ficar entre 0,01 e 100.' : 'Informe um valor de desconto maior que zero.');
    }
    if ($usosMax === false) msRedirect('cupons.php', 'erro', 'O limite de usos precisa ser um número inteiro.');
    if ($validade !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $validade);
        if (!$d || $d->format('Y-m-d') !== $validade) msRedirect('cupons.php', 'erro', 'Data de validade inválida.');
    }
    $validadeSql = $validade === '' ? null : $validade;

    if ($acao === 'criar') {
        $codigo = msCouponNormalize((string) ($_POST['codigo'] ?? ''));
        if (!msCouponValidCode($codigo)) msRedirect('cupons.php', 'erro', 'O código precisa ter de 3 a 30 letras, números, - ou _.');
        $pdo->prepare('INSERT INTO ms_cupons (codigo, tipo, valor, aplica_em, valido_ate, usos_max, por_cliente, ativo) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$codigo, $tipo, $valor, $aplica, $validadeSql, $usosMax, $porCliente, $ativo]);
        msRedirect('cupons.php', 'sucesso', 'Cupom ' . $codigo . ' criado.');
    }

    if (!$id) msRedirect('cupons.php', 'erro', 'Cupom inválido.');
    $pdo->prepare('UPDATE ms_cupons SET tipo = ?, valor = ?, aplica_em = ?, valido_ate = ?, usos_max = ?, por_cliente = ?, ativo = ? WHERE id = ?')
        ->execute([$tipo, $valor, $aplica, $validadeSql, $usosMax, $porCliente, $ativo, $id]);
    msRedirect('cupons.php', 'sucesso', 'Cupom atualizado. Reservas e pedidos já feitos não mudam.');
} catch (PDOException $e) {
    error_log('Erro no cupom: ' . $e->getMessage());
    $msg = (int) ($e->errorInfo[1] ?? 0) === 1062 ? 'Já existe um cupom com esse código.' : 'Não foi possível salvar o cupom.';
    msRedirect('cupons.php', 'erro', $msg);
}
