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
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pedidos · Agrobanc</title>
<link rel="stylesheet" href="feira.css">
<link rel="stylesheet" href="atendimento.css">
<script defer src="termos.js"></script>
<script defer src="retorno.js"></script>
<script defer src="pedido.js"></script>
</head>
<body>
<header><div class="linha"><a class="marca" href="index.php">Agrobanc</a><a href="conta.php">Minha conta</a></div></header>
<main>
<h1 id="titulo-pedido">Pedidos</h1>
<p role="status" id="estado-atendimento">Consultando…</p>
<a id="entrar-pedido" href="conta.php?voltar=feira" hidden>Entrar para continuar</a>
<nav id="voltar-atendimento" aria-label="Navegação dos pedidos"></nav>
<dl id="termos"></dl>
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
<ul id="lista-conversas"></ul>
<button type="button" id="mais-pedidos" hidden>Carregar mais pedidos</button>
<noscript><p>Ative JavaScript para consultar os pedidos.</p></noscript>
</main>
</body>
</html>
