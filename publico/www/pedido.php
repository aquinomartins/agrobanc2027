<?php
declare(strict_types=1);

header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'none'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTPS'] ?? '') !== 'on') {
    http_response_code(403);
    exit('Acesse por HTTPS.');
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
require_once __DIR__ . '/interface.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pedidos · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=9">
<link rel="stylesheet" href="atendimento.css">
<link rel="stylesheet" href="pedido.css">
<script defer src="rede.js?v=1"></script>
<script defer src="termos.js"></script>
<script defer src="retorno.js?v=2"></script>
<script defer src="pedido.js?v=3"></script>
</head>
<body class="aplicacao">
<?php cabecalhoAgrobanc('pedido'); ?>
<main class="pagina-pedidos">
<h1 id="titulo-pedido">Pedidos</h1>
<p role="status" id="estado-atendimento">Se os pedidos não abrirem, tente recarregar a página.</p>
<a id="recarregar-pedidos" href="">Tentar novamente</a>
<a id="entrar-pedido" href="conta.php?voltar=feira" hidden>Entrar para continuar</a>
<nav id="voltar-atendimento" aria-label="Navegação dos pedidos"></nav>
<h2 id="titulo-termos" hidden>Resumo do pedido</h2>
<dl id="termos" aria-labelledby="titulo-termos"></dl>
<section id="retirada-pedido" aria-label="Retirada e pagamento" hidden>
<h2>Acompanhamento</h2>
<p id="pagamento-pedido"></p>
<p id="recebimento-pedido"></p>
<div id="acoes-retirada" class="acoes-conversa"></div>
<div id="suporte-pedido"></div>
<button type="button" id="baixar-pedido">Baixar comprovante do pedido</button>
<details><summary>Histórico do pedido</summary><ol id="historico-pedido"></ol></details>
</section>
<form id="confirmar-pedido" hidden>
<button type="submit">Confirmar pedido para retirada</button>
</form>
<button type="button" id="verificar-pedido" hidden>Verificar pedido</button>
<ul id="lista-conversas" aria-label="Pedidos confirmados"></ul>
<button type="button" id="mais-pedidos" hidden>Carregar mais pedidos</button>
<noscript><p>Ative JavaScript para consultar os pedidos.</p></noscript>
</main>
<?php rodapeAgrobanc('pedido'); ?>
</body>
</html>
