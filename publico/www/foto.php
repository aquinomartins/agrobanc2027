<?php
declare(strict_types=1);

ini_set('display_errors', '0');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('Content-Security-Policy: default-src \'none\'; sandbox');
header('Cross-Origin-Resource-Policy: same-origin');

if (($_SERVER['HTTPS'] ?? '') !== 'on' || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    http_response_code(403);
    exit;
}
$id = $_GET['id'] ?? '';
$uso = $_GET['uso'] ?? '';
if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/iD', $id) || !in_array($uso, ['avatar', 'capa', 'segunda'], true)) {
    http_response_code(404);
    exit;
}
try {
    $privado = realpath(require __DIR__ . '/ligacao.php');
    $web = realpath($_SERVER['DOCUMENT_ROOT']);
    if (!$privado || !$web || str_starts_with($privado . '/', $web . '/')) {
        throw new RuntimeException();
    }
    require_once $privado . '/Feira/iniciar.php';
    $bytes = abrirFeira(__DIR__ . '/ligacao.php')->foto($id, $uso);
    if ($bytes === null) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/webp');
    header('Content-Length: ' . strlen($bytes));
    echo $bytes;
} catch (Agrobanc\Http\Falha $erro) {
    http_response_code($erro->status);
} catch (Throwable $erro) {
    http_response_code(503);
}
