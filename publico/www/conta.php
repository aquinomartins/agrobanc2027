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
require_once __DIR__ . '/interface.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="theme-color" content="#07543f">
<title>Minha conta · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=9">
<link rel="stylesheet" href="conta.css">
<link rel="stylesheet" href="bancas.css">
<script defer src="rede.js?v=1"></script>
<script defer src="retorno.js?v=2"></script>
<script src="bancas.js?v=2" defer></script>
<script src="conta.js?v=4" defer></script>
</head>
<body class="aplicacao">
<?php cabecalhoAgrobanc('conta'); ?>
<main id="conta">
<section class="painel">
<div id="conteudo"><h1>Minha conta</h1><p>Se o formulário não abrir, tente recarregar a página.</p></div>
<p id="aviso" role="status" tabindex="-1"></p>
<a id="repetir-conta" href="">Tentar novamente</a>
<noscript>Ative o JavaScript para gerenciar sua conta.</noscript>
</section>
<details class="privacidade"><summary>Privacidade e seus direitos</summary>
<p>Usamos o nome de exibição, e-mail, senha protegida por hash, registros de sessão e segurança para autenticar seu acesso e atender suas solicitações. O provedor de e-mail processa as mensagens da conta.</p>
<p>A chave privada e a verificação por rosto, digital ou PIN ficam sob controle do dispositivo. Guardamos a chave pública e os dados necessários para conferir o acesso.</p>
<p>Na conta, consulte seus dados, corrija o nome ou solicite acesso, correção, portabilidade, oposição, revisão ou exclusão. Acompanhe a resposta pelo protocolo. Não inclua senhas ou dados sensíveis.</p>
</details>
</main>
<?php rodapeAgrobanc('conta'); ?>
</body></html>
