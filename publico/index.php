<?php
header('Cache-Control: no-store, max-age=0');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'none'; object-src 'none'; frame-ancestors 'none'");
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#11573d">
<title>Agrobanc · Verificação da hospedagem</title>
<link rel="stylesheet" href="estilo.css?v=202">
<script defer src="teste.js?v=202"></script>
</head>
<body>
<header><div class="limite marca">
<svg viewBox="0 0 74 60" width="68" height="55" aria-hidden="true"><path fill="#e9a423" d="M23 24a14 14 0 0 1 28 0z"/><path d="M37 2v4M21 7l3 4M53 7l-3 4M64 16l-5 2M10 16l5 2" stroke="#e9a423" stroke-width="3" stroke-linecap="round"/><path fill="#75ad37" d="M2 30q15-7 40-1Q23 33 9 43zM12 46q16-13 41-16-19 8-29 24z"/><path fill="#11573d" d="M28 55Q42 32 72 27 52 38 45 55zM49 54q4-13 22-23-4 16-22 23"/></svg>
<div><b>Agrobanc</b><span>São Sebastião, DF</span></div><small>E01.1</small>
</div></header>
<main class="limite">
<p class="rotulo">Ambiente de teste</p>
<h1>Verificar hospedagem</h1>
<p id="intro">Confira se o PHP consegue ler e gravar no banco de teste. A gravação temporária será desfeita.</p>
<noscript>Ative o JavaScript para iniciar a verificação.</noscript>
<div id="login" class="box">
<label for="chave">Chave de teste</label>
<input id="chave" type="password" autocomplete="off" autocapitalize="none" spellcheck="false" maxlength="48" aria-describedby="ajuda">
<p class="ajuda" id="ajuda">Use a chave gerada no seu computador. Guarde a senha do banco apenas na configuração privada.</p>
<button id="entrar" type="button">Verificar agora</button>
</div>
<p id="aviso" aria-live="polite" role="status"></p>
<section id="resultados" hidden>
<div id="painel" class="box">
<div class="rotulo" id="titulo"></div>
<h2 id="marcador"></h2>
<p class="ajuda" id="proximo"></p>
</div>
<div id="lista" class="box"></div>
<p id="extras" class="ajuda"></p>
<div class="acoes"><button id="repetir" type="button">Verificar de novo</button><button id="sair" class="sec" type="button">Encerrar</button></div>
<button id="copiar" class="link" type="button">Copiar resultado sem senhas</button>
<textarea hidden id="texto" readonly aria-label="Resumo da verificação"></textarea>
</section>
<footer>Teste técnico com dados fictícios. O resultado vale para esta instalação e para os itens verificados.</footer>
</main></body></html>
