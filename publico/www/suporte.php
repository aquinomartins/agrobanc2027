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
<title>Atendimento de pedidos · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=9">
<link rel="stylesheet" href="atendimento.css">
<script defer src="rede.js?v=1"></script>
<script defer src="retorno.js?v=2"></script>
<script defer src="suporte.js?v=2"></script>
</head>
<body class="aplicacao">
<?php cabecalhoAgrobanc('suporte'); ?>
<main>
<h1 id="titulo-suporte">Atendimento de pedidos</h1>
<p id="estado-atendimento" role="status">Consultando…</p>
<nav id="voltar-atendimento" aria-label="Navegação do atendimento"></nav>
<section id="suporte"></section>
<noscript><p>Ative JavaScript para consultar os protocolos.</p></noscript>
</main>
<?php rodapeAgrobanc('suporte'); ?>
</body>
</html>
