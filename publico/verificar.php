<?php
declare(strict_types=1);

use Agrobanc\Http\Controlador;
use Agrobanc\Http\Falha;
use Agrobanc\Auditoria\Registro;

ini_set('display_errors', '0');
ini_set('log_errors', '0');
header('Cache-Control: private, no-store, max-age=0');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

$id = bin2hex(random_bytes(12));
header('X-Request-ID: ' . $id);
ob_start();
try {
    $pasta = realpath((string)require __DIR__ . '/ligacao.php');
    $raiz = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if (!$raiz || !$pasta || str_starts_with($pasta . DIRECTORY_SEPARATOR, $raiz . DIRECTORY_SEPARATOR)
        || !is_file($pasta . '/iniciar.php')) {
        throw new RuntimeException();
    }
    require_once $pasta . '/iniciar.php';
    $dados = Controlador::atender();
    $status = ($dados['ok'] ?? true) ? 200 : 503;
    $codigo = $status === 200 ? 'ok' : 'diagnostico';
} catch (Falha $falha) {
    $status = $falha->status;
    $codigo = $falha->codigo;
    $dados = ['erro' => $falha->getMessage()];
} catch (Throwable) {
    $status = 503;
    $codigo = 'indisponivel';
    $dados = ['erro' => 'Confira ligacao.php, a pasta privada, config.php e a versão do PHP.'];
}
ob_end_clean();
if (class_exists(Registro::class, false)) {
    Registro::requisicao($id, $status, $codigo);
} else {
    error_log("Agrobanc E01 $id indisponivel");
}
http_response_code($status);
echo json_encode(['requisicaoId' => $id, 'codigo' => $codigo] + $dados, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
