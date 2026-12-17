<?php
declare(strict_types=1);
// Serves a photo replaced in the admin. The URL carries ?v=<last change>,
// so the browser can cache it for a long time and still see a new photo.
require_once __DIR__ . '/config/database.php';

$chave = (string) ($_GET['k'] ?? '');
if (!preg_match('/^[a-z0-9_]{1,20}(:[^\/\\\\]{1,60})?$/u', $chave)) {
    http_response_code(404);
    exit;
}
$pdo = getDBConnection();
$st = $pdo->prepare('SELECT imagem, tipo FROM ms_imagens WHERE chave = ? LIMIT 1');
$st->execute([$chave]);
$foto = $st->fetch();
if (!$foto || !in_array($foto['tipo'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
    http_response_code(404);
    exit;
}
header('Content-Type: ' . $foto['tipo']);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: public, max-age=31536000, immutable');
echo $foto['imagem'];
