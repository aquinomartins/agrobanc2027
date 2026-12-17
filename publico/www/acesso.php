<?php
declare(strict_types=1);

use Agrobanc\Contas\Servico;
use Agrobanc\Http\Falha;
use Agrobanc\Persistencia\Conexao;

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
$ref = bin2hex(random_bytes(12));
header('X-Request-Id: ' . $ref);
$valida = false;
try {
    if (($_SERVER['HTTPS'] ?? '') !== 'on' || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
        http_response_code(403);
        exit('{"erro":"origem"}');
    }
    $pasta = realpath(require __DIR__ . '/ligacao.php');
    $web = realpath($_SERVER['DOCUMENT_ROOT']);
    if (!$pasta || !$web || str_starts_with($pasta . '/', $web . '/') || !defined('PASSWORD_ARGON2ID')) {
        throw new RuntimeException();
    }
    $cfg = require $pasta . '/Contas/config.php';
    require_once $pasta . '/Http/Falha.php';
    require_once $pasta . '/Nucleo/carregar.php';
    require_once $pasta . '/Persistencia/Conexao.php';
    require_once $pasta . '/Contas/Servico.php';
    if (!preg_match('/^[a-f0-9]{64}$/D', $cfg['segredo'] ?? '') || !is_bool($cfg['chaves'] ?? null)
        || !filter_var($cfg['remetente'] ?? '', FILTER_VALIDATE_EMAIL)
        || !preg_match('/^[a-z0-9.-]+(:[0-9]{1,5})?$/D', $cfg['dominio'] ?? '')) {
        throw new RuntimeException();
    }
    $post = $_SERVER['REQUEST_METHOD'] === 'POST';
    if (($_SERVER['HTTP_HOST'] ?? '') !== $cfg['dominio']
        || ($post && ($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . $cfg['dominio'])) {
        throw new Falha(403, 'origem', '');
    }
    $limite = isset($_GET['foto']) ? 5350000 : 24576;
    if ($post && (!preg_match('~^application/json(?:;\s*charset=utf-8)?$~iD', $_SERVER['CONTENT_TYPE'] ?? '')
        || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $limite)) {
        throw new Falha(400, 'formato', '');
    }
    session_name('__Host-agrobanc');
    if (!session_start(['use_strict_mode' => 1, 'use_cookies' => 1, 'use_only_cookies' => 1, 'use_trans_sid' => 0,
        'cookie_domain' => '', 'cookie_path' => '/', 'cookie_secure' => 1, 'cookie_httponly' => 1,
        'cookie_samesite' => 'Lax', 'cookie_lifetime' => 0, 'gc_maxlifetime' => 43200, 'cache_limiter' => ''])) {
        throw new RuntimeException();
    }
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    if ($post && !hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        throw new Falha(403, 'csrf', '');
    }
    $valida = true;
    $dados = ['acao' => match (true) {
        isset($_GET['atendimento']) => 'estadoAtendimento',
        isset($_GET['feira']) => 'colecao',
        default => 'estado',
    }];
    if ($post) {
        $corpo = file_get_contents('php://input', false, null, 0, $limite + 1);
        if ($corpo === false || strlen($corpo) > $limite) {
            throw new Falha(400, 'formato', '');
        }
        $dados = json_decode($corpo, true, 6);
    }
    if (!is_string($dados['acao'] ?? null) || ($post && (isset($_GET['foto']) !== in_array($dados['acao'], ['foto','publicarProduto'], true)))) {
        throw new Falha(400, 'formato', '');
    }
    $servico = new Servico(Conexao::abrir($cfg), $cfg, $ref);
    $saida = ['dados' => $servico->executar($dados['acao'], $dados)];
    $servico->enviarCookieDispositivo();
} catch (Agrobanc\Pedidos\RevisaoPedido $e) {
    http_response_code(409);
    $saida = ['erro'=>'alterado','dados'=>['cotacao'=>$e->cotacao]];
} catch (Falha $e) {
    http_response_code($e->status);
    $saida = ['erro' => $e->codigo];
} catch (Throwable $e) {
    $erro = 'indisponivel';
    $diagnostico = get_class($e);
    if (($dados['acao'] ?? null) === 'publicarProduto' && $e instanceof PDOException) {
        $codigoMysql = (int)($e->errorInfo[1] ?? 0);
        $erro = match ($codigoMysql) {
            1044, 1142, 1143 => 'publicacaoPermissoes',
            1054, 1146 => 'publicacaoBanco',
            default => $erro,
        };
        $diagnostico .= " publicarProduto mysql=$codigoMysql";
    }
    error_log("Agrobanc contas $ref $diagnostico");
    http_response_code(503);
    $saida = ['erro' => $erro];
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
echo json_encode($saida + ['ref' => $ref, 'csrf' => $valida ? $_SESSION['csrf'] : null], JSON_THROW_ON_ERROR);
