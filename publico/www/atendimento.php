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
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= isset($_GET['cotacao']) ? 'Cotação' : 'Conversas' ?> · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=9">
<link rel="stylesheet" href="atendimento.css?v=2">
<script defer src="rede.js?v=1"></script>
<script defer src="retorno.js?v=2"></script>
<script defer src="termos.js"></script>
<script defer src="atendimento.js?v=3"></script>
</head>
<body class="aplicacao">
<?php cabecalhoAgrobanc('atendimento'); ?>
<main class="pagina-atendimento">
<h1 id="titulo-atendimento"><?= isset($_GET['cotacao']) ? 'Cotação' : 'Conversas' ?></h1>
<p role="status" id="estado-atendimento">Se a tela não abrir, tente recarregar.</p>
<a id="recarregar" href="">Tentar novamente</a>
<a id="entrar-atendimento" href="conta.php?voltar=feira" hidden>Entrar para continuar</a>
<nav id="voltar-atendimento" aria-label="Atalhos de atendimento"></nav>
<section id="caixa-conversas" aria-label="Conversas" hidden>
<ul id="lista-conversas"></ul>
<button id="mais-conversas" type="button" hidden>Carregar mais conversas</button>
</section>
<section id="conversa" aria-label="Conversa privada" hidden>
<div class="acoes-conversa">
<button id="anteriores" type="button" hidden>Mensagens anteriores</button>
<button id="atualizar-mensagens" type="button">Atualizar mensagens</button>
</div>
<ol id="mensagens" aria-label="Mensagens" tabindex="0"></ol>
<form id="enviar">
<label class="apenas-leitor" for="texto">Mensagem</label>
<textarea id="texto" rows="2" maxlength="2000" placeholder="Escreva uma mensagem" required></textarea>
<button type="submit" aria-label="Enviar mensagem">Enviar</button>
</form>
</section>
<section id="cotacao" aria-label="Cotação da oferta" hidden>
<form id="calcular">
<label>Pacotes <input name="pacotes" type="number" min="1" max="1000000" step="1" required></label>
<label>Modalidade <select name="modalidade"><option value="retirada">Retirada</option><option value="entrega">Entrega a combinar</option></select></label>
<button type="submit">Calcular cotação</button>
</form>
<dl id="termos"></dl>
<button type="button" id="revisar-pedido" hidden>Revisar pedido</button>
</section>
<noscript><p>Ative o JavaScript para consultar cotações ou participar da conversa.</p></noscript>
</main>
<?php rodapeAgrobanc('atendimento'); ?>
</body>
</html>
