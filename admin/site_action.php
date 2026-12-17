<?php
declare(strict_types=1);
require_once __DIR__ . '/_auth.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/commerce.php';
require_once __DIR__ . '/../config/site-config.php';
requireAdmin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit; }
requireValidCsrf();

$acao = (string) ($_POST['acao'] ?? '');
$volta = 'site.php';

/** Only known slots: the fixed ones and one per existing service. */
function siteChaveValida(PDO $pdo, string $chave): bool
{
    if (isset(MS_FOTOS_FIXAS[$chave])) return true;
    if (str_starts_with($chave, 'servico:')) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM servicos WHERE nome = ?');
        $st->execute([substr($chave, 8)]);
        return (int) $st->fetchColumn() > 0;
    }
    return false;
}

function siteLinha(string $v, int $max): string
{
    $v = trim(preg_replace('/\s+/u', ' ', $v) ?? '');
    return mb_substr($v, 0, $max);
}

try {
    $pdo = getDBConnection();

    if ($acao === 'endereco') {
        $dados = [
            'endereco' => siteLinha((string) ($_POST['endereco'] ?? ''), 120),
            'bairro' => siteLinha((string) ($_POST['bairro'] ?? ''), 80),
            'cidade' => siteLinha((string) ($_POST['cidade'] ?? ''), 80),
            'uf' => strtoupper(trim((string) ($_POST['uf'] ?? ''))),
            'cep' => preg_replace('/\D+/', '', (string) ($_POST['cep'] ?? '')) ?? '',
        ];
        if (mb_strlen($dados['endereco']) < 3 || mb_strlen($dados['cidade']) < 2) msRedirect($volta, 'erro', 'Preencha a rua com o número e a cidade.');
        if (!isset(MS_UFS[$dados['uf']])) msRedirect($volta, 'erro', 'Escolha o estado.');
        if ($dados['cep'] !== '' && strlen($dados['cep']) !== 8) msRedirect($volta, 'erro', 'O CEP precisa ter 8 números.');
        if ($dados['cep'] !== '') $dados['cep'] = substr($dados['cep'], 0, 5) . '-' . substr($dados['cep'], 5);
        $st = $pdo->prepare('INSERT INTO ms_config (chave, valor) VALUES (?, ?) ON DUPLICATE KEY UPDATE valor = VALUES(valor)');
        $pdo->beginTransaction();
        foreach ($dados as $chave => $valor) $st->execute([$chave, $valor]);
        $pdo->commit();
        msRedirect($volta, 'sucesso', 'Endereço salvo. O site já mostra o novo endereço.');
    }

    $chave = (string) ($_POST['chave'] ?? '');
    if (!siteChaveValida($pdo, $chave)) msRedirect($volta, 'erro', 'Foto inválida.');

    if ($acao === 'restaurar') {
        $pdo->prepare('DELETE FROM ms_imagens WHERE chave = ?')->execute([$chave]);
        msRedirect($volta, 'sucesso', 'A foto original voltou.');
    }

    if ($acao === 'foto') {
        $file = $_FILES['foto'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) msRedirect($volta, 'erro', 'Escolha uma foto.');
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE || ($file['size'] ?? 0) > 3 * 1024 * 1024) {
            msRedirect($volta, 'erro', 'A foto passou de 3 MB. Tente outra ou tire um print dela.');
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] < 100) msRedirect($volta, 'erro', 'Não foi possível receber a foto. Tente de novo.');
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) msRedirect($volta, 'erro', 'Use uma foto JPG, PNG ou WebP.');
        $dims = @getimagesize($file['tmp_name']);
        if (!$dims || $dims[0] < 200 || $dims[1] < 200 || $dims[0] > 8000 || $dims[1] > 8000) msRedirect($volta, 'erro', 'A foto precisa ter pelo menos 200 × 200 pixels.');
        $bytes = file_get_contents($file['tmp_name']);
        if ($bytes === false) msRedirect($volta, 'erro', 'Não foi possível ler a foto.');
        $alt = siteLinha((string) ($_POST['alt'] ?? ''), 160);
        $st = $pdo->prepare('INSERT INTO ms_imagens (chave, imagem, tipo, alt) VALUES (?, ?, ?, ?) ON DUPLICATE KEY UPDATE imagem = VALUES(imagem), tipo = VALUES(tipo), alt = VALUES(alt), atualizado_em = CURRENT_TIMESTAMP');
        $st->bindValue(1, $chave);
        $st->bindValue(2, $bytes, PDO::PARAM_LOB);
        $st->bindValue(3, $mime);
        $st->bindValue(4, $alt);
        $st->execute();
        msRedirect($volta, 'sucesso', 'Foto trocada. Ela já aparece no site.');
    }

    msRedirect($volta, 'erro', 'Ação inválida.');
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
    error_log('Erro em fotos e endereço: ' . $e->getMessage());
    msRedirect($volta, 'erro', 'Não foi possível salvar. Tente de novo.');
}
