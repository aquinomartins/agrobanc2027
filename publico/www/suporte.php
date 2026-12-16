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
<title>Atendimento de pedidos · Agrobanc</title>
<link rel="stylesheet" href="feira.css">
<link rel="stylesheet" href="atendimento.css">
<script defer src="suporte.js"></script>
</head>
<body>
<header><div class="linha"><a class="marca" href="index.php">Agrobanc</a><a href="conta.php">Minha conta</a></div></header>
<main>
<h1 id="titulo-suporte">Atendimento de pedidos</h1>
<p id="estado-atendimento" role="status">Consultando…</p>
<nav id="voltar-atendimento" aria-label="Navegação do atendimento"></nav>
<section id="suporte"></section>
<noscript><p>Ative JavaScript para consultar os protocolos.</p></noscript>
</main>
</body>
</html>
