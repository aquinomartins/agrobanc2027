<?php
declare(strict_types=1);

use Agrobanc\Feira\{Entrada, Filtros};
use Agrobanc\Http\Falha;

ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');
header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');
$ref = bin2hex(random_bytes(12));
header('X-Request-Id: ' . $ref);
try {
    if (($_SERVER['HTTPS'] ?? '') !== 'on') {
        http_response_code(403);
        exit('{"erro":"origem"}');
    }
    $metodo = $_SERVER['REQUEST_METHOD'] ?? '';
    if (!in_array($metodo, ['GET','POST'], true)) {
        header('Allow: GET, POST');
        http_response_code(405);
        exit('{"erro":"metodo"}');
    }
    $pasta = realpath(require __DIR__ . '/ligacao.php');
    $web = realpath($_SERVER['DOCUMENT_ROOT']);
    if (!$pasta || !$web || str_starts_with($pasta . '/', $web . '/')) {
        throw new RuntimeException();
    }
    require_once $pasta . '/Feira/iniciar.php';
    $comparacoes = abrirComparacoes(__DIR__ . '/ligacao.php');
    if ($metodo === 'POST') {
        if (($_SERVER['HTTP_ORIGIN'] ?? '') !== 'https://' . ($_SERVER['HTTP_HOST'] ?? '')) {
            throw new Falha(403, 'origem', '');
        }
        if (($_SERVER['CONTENT_TYPE'] ?? '') !== 'application/json') {
            throw new Falha(400, 'evento', '');
        }
        $corpo = file_get_contents('php://input', false, null, 0, 513);
        $dados = is_string($corpo) && strlen($corpo) <= 512 ? json_decode($corpo, true, 4) : null;
        if (!is_array($dados) || !is_int($dados['posicao'] ?? null) || !is_string($dados['evento'] ?? null)) {
            throw new Falha(400, 'evento', '');
        }
        if ($dados['evento'] === 'trocar') {
            $troca = $comparacoes->trocar($dados, Entrada::sessao(false));
            ob_start();
            mostrarPar($troca['par']);
            $troca['html'] = ob_get_clean();
            echo json_encode(['dados' => $troca, 'ref' => $ref], JSON_THROW_ON_ERROR);
            exit;
        }
        $comparacoes->registrar(Entrada::id($dados['id'] ?? null), Entrada::sessao(false), $dados['posicao'], $dados['evento']);
        http_response_code(204);
        exit;
    }
    $dados = array_key_exists('id', $_GET)
        ? $comparacoes->consultar(Entrada::id($_GET['id']), Entrada::sessao(false))
        : $comparacoes->buscar(Filtros::ler($_GET), Entrada::sessao(true));
    $resposta = ['dados' => $dados];
} catch (Falha $e) {
    http_response_code($e->status);
    $resposta = ['erro' => $e->codigo];
} catch (Throwable $erro) {
    error_log("Agrobanc comparacao $ref " . get_class($erro));
    http_response_code(503);
    $resposta = ['erro' => 'indisponivel'];
}
echo json_encode($resposta + compact('ref'), JSON_THROW_ON_ERROR);
