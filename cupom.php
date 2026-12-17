<?php
declare(strict_types=1);
// Preview of a coupon for the booking form and the store cart. The real
// check happens again when the booking or the order is saved.
require_once __DIR__ . '/config/security.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/loyalty.php';
startSecureSession();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function cupomResponde(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

// Light brake against guessing codes: 20 checks per 10 minutes per session.
$agora = time();
$tentativas = array_values(array_filter((array) ($_SESSION['cupom_checks'] ?? []), fn($t) => is_int($t) && $t > $agora - 600));
if (count($tentativas) >= 20) {
    cupomResponde(429, ['ok' => false, 'mensagem' => 'Muitas tentativas. Espere alguns minutos.']);
}
$tentativas[] = $agora;
$_SESSION['cupom_checks'] = $tentativas;

$escopo = (string) ($_GET['escopo'] ?? '');
$valor = filter_var($_GET['valor'] ?? null, FILTER_VALIDATE_FLOAT);
if (!in_array($escopo, ['servicos', 'loja'], true) || $valor === false || $valor < 0 || $valor > 100000) {
    cupomResponde(422, ['ok' => false, 'mensagem' => 'Pedido inválido.']);
}
$cliente = [];
if ($escopo === 'servicos' && isset($_SESSION['usuario']['id'])) {
    $cliente = ['usuario_id' => (int) $_SESSION['usuario']['id']];
}
try {
    $res = msCouponApply(getDBConnection(), (string) ($_GET['codigo'] ?? ''), $escopo, (float) $valor, $cliente);
} catch (Throwable $e) {
    error_log('Falha ao checar cupom: ' . $e->getMessage());
    cupomResponde(500, ['ok' => false, 'mensagem' => 'Não foi possível checar o cupom agora.']);
}
if (!$res['ok']) {
    cupomResponde(200, ['ok' => false, 'mensagem' => $res['erro']]);
}
cupomResponde(200, [
    'ok' => true,
    'codigo' => $res['cupom']['codigo'],
    'tipo' => $res['cupom']['tipo'],
    'valor' => (float) $res['cupom']['valor'],
    'desconto' => $res['desconto'],
    'mensagem' => msCouponLabel($res['cupom']) . ' aplicado.',
]);
