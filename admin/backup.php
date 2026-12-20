<?php
declare(strict_types=1);
// Downloads a spreadsheet copy (CSV) of the data. POST + CSRF + admin only; never includes password hashes.
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/commerce.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
requireValidCsrf();

$consultas = [
    'clientes' => [
        'SELECT id, nome, email, telefone, data_cadastro FROM usuarios ORDER BY id',
        ['ID', 'Nome', 'E-mail', 'Telefone', 'Cadastrado em'],
    ],
    'agendamentos' => [
        "SELECT a.id, a.data_agendamento, u.nome, u.telefone, a.servico, a.preco_cobrado, a.desconto, a.bc_pago, a.status, a.comparecimento, a.observacoes
         FROM agendamentos a JOIN usuarios u ON u.id = a.usuario_id ORDER BY a.data_agendamento",
        ['ID', 'Data e hora', 'Cliente', 'Telefone', 'Serviço', 'Valor cobrado', 'Desconto', 'BarberCoins usadas', 'Situação', 'Comparecimento', 'Observações'],
    ],
    'pedidos' => [
        'SELECT id, criado_em, cliente_nome, telefone, total, desconto, status, finalizado_em, observacao FROM ms_pedidos ORDER BY id',
        ['ID', 'Criado em', 'Cliente', 'Telefone', 'Total', 'Desconto', 'Situação', 'Finalizado em', 'Observação'],
    ],
];
$tipo = (string) ($_POST['tipo'] ?? '');
if (!isset($consultas[$tipo])) { msRedirect('sistema.php', 'erro', 'Escolha o que baixar.'); }

try {
    $pdo = getDBConnection();
    [$sql, $cabecalho] = $consultas[$tipo];
    $linhas = $pdo->query($sql);

    // A cell that starts with = + - @ would run as a formula in Excel: neutralize it.
    $celula = static function ($v): string {
        $v = (string) ($v ?? '');
        return $v !== '' && strpbrk($v[0], "=+-@\t\r") !== false ? "'" . $v : $v;
    };

    $nome = 'ms-barbearia-' . $tipo . '-' . date('Y-m-d') . '.csv';
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $nome . '"');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // so Excel reads accents correctly
    fputcsv($out, $cabecalho, ';', '"', '');
    foreach ($linhas as $r) {
        fputcsv($out, array_map($celula, array_values($r)), ';', '"', '');
    }
    fclose($out);
} catch (Throwable $e) {
    error_log('Erro no backup: ' . $e->getMessage());
    msRedirect('sistema.php', 'erro', 'Não foi possível gerar a planilha.');
}
