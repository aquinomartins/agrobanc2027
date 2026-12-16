<?php
declare(strict_types=1);

header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");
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
<title>Avisos e acompanhamento · Agrobanc</title>
<link rel="stylesheet" href="feira.css">
<link rel="stylesheet" href="atendimento.css">
<script defer src="avisos.js"></script>
</head>
<body>
<header><div class="linha"><a class="marca" href="index.php">Agrobanc</a><a href="conta.php">Minha conta</a></div></header>
<main>
<h1 id="titulo-avisos">Avisos e acompanhamento</h1>
<p role="status" id="estado-avisos">Consultando…</p>
<div id="acompanhamento"></div>
<noscript><p>Ative JavaScript para consultar os avisos.</p></noscript>
</main>
</body>
</html>
