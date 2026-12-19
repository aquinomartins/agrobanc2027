<?php
declare(strict_types=1);

header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; img-src 'self' blob:; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
if (($_SERVER['HTTPS'] ?? '') !== 'on') {
    http_response_code(403);
    exit('Acesse por HTTPS.');
}
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)) {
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
<title>Publicar produto · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=9">
<link rel="stylesheet" href="atendimento.css">
<script defer src="rede.js?v=1"></script>
<script defer src="retorno.js?v=2"></script>
<script defer src="publicar.js?v=6"></script>
</head>
<body class="aplicacao">
<?php cabecalhoAgrobanc('publicar'); ?>
<main class="publicacao">
<h1>Publicar produto</h1>
<p id="nome-banca"></p>
<p id="referencia-publicacao" hidden></p>
<p id="estado-publicacao" role="status">Se o formulário não abrir, tente recarregar a página.</p>
<a id="entrar-publicacao" href="conta.php?voltar=feira" hidden>Entrar para publicar</a>
<a id="repetir-publicacao" href="">Tentar novamente</a>
<form id="publicacao" method="post" hidden>
<div class="publicacao-linha">
<label>Tirar foto do produto
<input name="camera" type="file" accept="image/jpeg,image/png,image/webp" capture="environment"></label>
<label>Escolher foto da galeria
<input name="foto" type="file" accept="image/jpeg,image/png,image/webp"></label>
</div>
<img id="previa-publicacao" width="140" height="140" alt="Prévia da foto do produto" hidden>
<label>Nome do produto
<input name="nomeProduto" autocomplete="off" placeholder="Ex. Ovos caipiras" maxlength="120" required></label>
<div class="publicacao-linha">
<label>Preço por pacote (R$)
<input name="preco" inputmode="decimal" placeholder="Ex. 16,00" maxlength="12" required></label>
<label>Pacotes em estoque
<input name="saldo" type="number" min="1" max="1000000" value="1" required></label>
<label>Conteúdo do pacote
<input name="conteudo" type="number" min="1" max="1000000" value="1" required></label>
<label>Unidade do conteúdo
<select name="unidade"><option value="un">Unidades</option><option value="g">Gramas</option><option value="ml">Mililitros</option></select></label>
</div>
<label>Ponto público de retirada
<input name="ponto" maxlength="200" required></label>
<label>Cidade ou região
<input name="localidade" maxlength="100" placeholder="Ex. São Sebastião, DF"></label>
<div class="publicacao-linha">
<label>Retirada de (Brasília)
<input name="inicio" type="datetime-local" required></label>
<label>Retirada até (Brasília)
<input name="fim" type="datetime-local" required></label>
</div>
<label>Categoria para comparação
<select name="categoria"><option value="">Sugerir automaticamente</option></select></label>
<label id="nova-categoria-publicacao" hidden>Nome da nova categoria
<input name="novaCategoria" maxlength="80" disabled></label>
<details>
<summary>Descrição e opções de venda</summary>
<label>Variedade ou tipo
<input name="variedade" maxlength="80"></label>
<label>Embalagem
<input name="embalagem" maxlength="80"></label>
<label>Açúcar adicionado
<select name="acucar"><option value="nao_informado">Não informado</option><option value="sem">Sem açúcar adicionado</option><option value="com">Com açúcar adicionado</option></select></label>
<label>Recado ao comprador
<input name="recado" maxlength="240"></label>
<label class="publicacao-opcao"><input type="checkbox" name="venda" checked>Permitir compra direta para retirada</label>
</details>
<button type="submit">Publicar oferta</button>
</form>
<nav id="resultado-publicacao" aria-label="Oferta publicada"></nav>
<noscript><p>Ative JavaScript para publicar uma oferta.</p></noscript>
</main>
<?php rodapeAgrobanc('publicar'); ?>
</body>
</html>
