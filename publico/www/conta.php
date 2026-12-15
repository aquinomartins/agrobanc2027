<?php
declare(strict_types=1);

header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; connect-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'none'");
header('Permissions-Policy: camera=(self), microphone=(), publickey-credentials-create=(self), publickey-credentials-get=(self)');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTPS'] ?? '') !== 'on') {
    http_response_code(403);
    exit('Acesse por HTTPS.');
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#07543f">
<title>Minha conta · Agrobanc</title>
<link rel="stylesheet" href="feira.css">
<link rel="stylesheet" href="conta.css">
<link rel="stylesheet" href="bancas.css">
<script src="bancas.js" defer></script>
<script src="conta.js" defer></script>
</head>
<body>
<header><div class="linha"><a class="marca" href="index.php">Agrobanc</a><a href="index.php">Voltar à feira</a></div></header>
<main id="conta">
<section class="painel">
<div id="conteudo" aria-busy="true"><h1>Minha conta</h1><p>Consultando sua sessão…</p></div>
<p id="aviso" role="status" tabindex="-1"></p>
<noscript>Ative o JavaScript para gerenciar sua conta.</noscript>
</section>
<details class="privacidade"><summary>Privacidade e seus direitos</summary>
<p>Usamos o nome de exibição, e-mail, senha protegida por hash, registros de sessão e segurança para autenticar seu acesso e atender suas solicitações. O provedor de e-mail processa as mensagens da conta.</p>
<p>A chave privada e a verificação por rosto, digital ou PIN ficam sob controle do dispositivo. Guardamos a chave pública e os dados necessários para conferir o acesso.</p>
<p>Na conta, consulte seus dados, corrija o nome ou solicite acesso, correção, portabilidade, oposição, revisão ou exclusão. Acompanhe a resposta pelo protocolo. Não inclua senhas ou dados sensíveis.</p>
</details>
</main>
</body></html>
