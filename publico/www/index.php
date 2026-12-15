<?php
declare(strict_types=1);

use Agrobanc\Feira\Catalogo;
use Agrobanc\Nucleo\{Motor, Politica};
use Agrobanc\Persistencia\Conexao;

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
if (($_SERVER['HTTPS'] ?? '') !== 'on') {
    http_response_code(403);
    exit('Acesse a feira por HTTPS.');
}
$busca = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$modo = $_GET['ordem'] ?? 'antecipar';
$dia = filter_var($_GET['dia'] ?? 0, FILTER_VALIDATE_INT);
$pagina = filter_var($_GET['pagina'] ?? 1, FILTER_VALIDATE_INT);
if (!in_array($modo, ['preco', 'antecipar'], true) || !in_array($dia, [0, 6, 7], true)
    || $pagina < 1 || $pagina > 10000 || !preg_match('/\A.{0,80}\z/u', $busca)) {
    http_response_code(400);
    exit('Filtros inválidos. <a href="index.php">Voltar à feira</a>');
}
try {
    $pasta = realpath(require __DIR__ . '/ligacao.php');
    $web = realpath($_SERVER['DOCUMENT_ROOT']);
    if (!$pasta || !$web || str_starts_with($pasta . '/', $web . '/')) {
        throw new RuntimeException();
    }
    $config = require $pasta . '/Feira/config.php';
    if (!is_string($config['dominio'] ?? null) || $config['dominio'] !== ($_SERVER['HTTP_HOST'] ?? '')) {
        http_response_code(421);
        exit('Endereço da feira inválido.');
    }
    require_once $pasta . '/Nucleo/carregar.php';
    require_once $pasta . '/Persistencia/Conexao.php';
    require_once $pasta . '/Feira/Catalogo.php';
    $motor = new Motor([new Politica('feira', 0, 253402300799, 500, 0)]);
    $feira = (new Catalogo(Conexao::abrir($config)))->feira($motor, $busca, $modo, $dia, $pagina);
} catch (Throwable $erro) {
    http_response_code(503);
    $referencia = bin2hex(random_bytes(8));
    error_log("Agrobanc feira $referencia " . get_class($erro));
}

function h(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dinheiro(int $v): string
{
    return 'R$ ' . number_format(intdiv($v, 100), 0, ',', '.') . ($v % 100 ? sprintf(',%02d', $v % 100) : '');
}

function medida(array $o): string
{
    $n = $o['conteudo'];
    if ($o['unidade'] === 'un') {
        return "$n un.";
    }
    if ($n % 1000 === 0) {
        return intdiv($n, 1000) . ($o['unidade'] === 'g' ? ' kg' : ' L');
    }
    return $n . ' ' . $o['unidade'];
}

function retirada(int $tempo): string
{
    $local = (new DateTimeImmutable("@$tempo"))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    $dia = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'][$local->format('w')];
    return $dia . ', ' . $local->format('d/m · H:i');
}

function linkPagina(int $n): string
{
    global $busca, $modo, $dia;
    return h('?' . http_build_query(['q' => $busca, 'ordem' => $modo, 'dia' => $dia, 'pagina' => $n]));
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#07543f">
<title>Feira de São Sebastião · Agrobanc</title>
<link rel="stylesheet" href="feira.css">
<script defer src="feira.js"></script>
</head>
<body>
<header><div class="linha">
<a class="marca" href="index.php" aria-label="Agrobanc, início">
<svg viewBox="0 0 64 64" width="52" height="52" aria-hidden="true">
<path stroke="#eda914" stroke-width="3" stroke-linecap="round" d="M32 3v6M21 6l2 5M11 13l4 4M5 24l6 1M43 6l-2 5M53 13l-4 4M59 24l-6 1"/>
<path fill="#f8b829" d="M15 30a17 17 0 0 1 34 0Q32 25 15 30"/>
<path fill="#83b737" d="M2 34Q18 28 31 33Q19 38 12 48Q5 42 2 34M15 51Q30 30 60 30Q35 38 25 57Q20 56 15 51"/>
<path fill="#328044" d="M29 58Q40 38 62 33Q56 47 49 54Q39 60 29 58"/>
</svg><span>Agrobanc<small>São Sebastião, DF</small></span></a>
<a class="conta-link" href="conta.php">Minha conta</a>
</div></header>
<main>
<h1>Feira de ofertas</h1>
<p class="sub">As melhores ofertas reunidas num só lugar!</p>
<?php if (isset($referencia)): ?>
<section class="vazio"><h2>Feira indisponível</h2><p>Tente novamente em instantes.</p>
<small>Referência <?= $referencia ?></small></section>
<?php else: ?>
<form class="busca" action="index.php">
<label class="campo"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
<input type="search" name="q" aria-label="Pesquisar ofertas" placeholder="Pesquisar ofertas" value="<?= h($busca) ?>" maxlength="80"></label>
<select name="dia" aria-label="Dia de retirada">
<?php foreach ([0 => 'Qualquer dia', 6 => 'Sexta', 7 => 'Sábado'] as $valor => $rotulo): ?>
<option value="<?= $valor ?>" <?= $valor === $dia ? 'selected' : '' ?>><?= $rotulo ?></option>
<?php endforeach ?>
</select>
<button type="submit" name="ordem" value="<?= $modo ?>">Buscar</button>
<div class="abas">
<?php foreach (['antecipar' => 'Recomendadas', 'preco' => 'Menor preço'] as $v => $nome): ?>
<button type="submit" name="ordem" value="<?= $v ?>" aria-pressed="<?= $v === $modo ? 'true' : 'false' ?>"><?= $nome ?></button>
<?php endforeach ?>
</div>
</form>
<p class="nota"><?= $modo === 'preco' ? 'Menor preço por kg, litro ou dúzia em bancas diferentes.'
    : 'Primeiro o menor preço por unidade. A segunda opção prioriza retirada mais cedo por até 5% a mais.' ?></p>
<?php if (!$feira['pares']): ?>
<section class="vazio">
<?php if ($pagina > 1 || $busca !== '' || $dia): ?>
<h2>Nenhuma oferta encontrada</h2><a href="index.php">Limpar filtros</a>
<?php else: ?>
<h2>Ainda não há ofertas disponíveis</h2><p>As ofertas aparecerão aqui quando as bancas abrirem a retirada.</p>
<?php endif ?>
</section>
<?php endif ?>
<div class="grade">
<?php foreach ($feira['pares'] as $grupo):
    $itens = $grupo['itens'];
    $a = $grupo['analise'];
    $titulo = h($itens[0]['nome']);
    $ref = $itens[0]['referencia'];
?>
<section class="produto">
<h2><?= $titulo ?></h2>
<?php foreach ($itens as $i => $item):
    $loja = h($item['vendedor']);
    $foto = 'fotos/' . $item['id'] . '-' . $item['revisao'] . '.webp';
?>
<div class="fala pos<?= $i ?>"><b aria-hidden="true"><?= h(preg_replace('/^(.).*$/us', '$1', $item['vendedor'])) ?></b>
<p><strong><?= $loja ?></strong><?= h($item['recado']) ?></p></div>
<article>
<?php if (is_file(__DIR__ . '/' . $foto)): ?>
<img width="88" height="88" alt="<?= $titulo ?>" src="<?= $foto ?>" loading="lazy">
<?php endif ?>
<div class="dados"><strong><?= $titulo ?></strong><span><?= $loja ?></span>
<small>Retirada · <?= retirada($item['retirada']) ?></small></div>
<div class="preco"><?= dinheiro($item['preco']) ?><small><?= medida($item) ?></small></div>
<details><summary>Ver oferta</summary>
<p><?= dinheiro($item['unitario']) ?> por <?= $ref ?> · Mínimo de <?= $item['minimo'] ?> <?= $item['minimo'] === 1 ? 'pacote' : 'pacotes' ?></p>
<p>Compra mínima de <strong><?= dinheiro($item['total']) ?></strong> para retirada em São Sebastião, DF.</p>
</details>
</article>
<?php endforeach ?>
<?php if ($a):
    [$barata, $cara] = $itens[0]['id'] === $a['menor'] ? $itens : array_reverse($itens);
    $pct = $a['decimosPercentuais'];
?>
<aside>
<h3>Análise do Agrobanc</h3><small>Preço por <?= $ref ?></small>
<?php foreach ($itens as $item): ?>
<div class="barra"><span><?= h($item['vendedor']) ?></span>
<meter aria-label="Preço relativo de <?= h($item['vendedor']) ?>" min="0" max="<?= max(1, $cara['unitario']) ?>" value="<?= $item['unitario'] ?>"></meter>
<strong><?= dinheiro($item['unitario']) ?></strong></div>
<?php endforeach ?>
<?php if (!$a['razao'][0]): ?>
<strong>Mesmo preço por <?= $ref ?>.</strong>
<?php elseif (!$a['economia']): ?>
<strong>A diferença por <?= $ref ?> é menor que um centavo.</strong>
<?php else: ?>
<strong><?= h($barata['vendedor']) ?> custa <?= dinheiro($a['economia']) ?> a menos por <?= $ref ?>.</strong>
<small><?= $pct ? str_replace('.', ',', (string)($pct / 10)) . '%' : 'Menos de 0,1%' ?> abaixo da oferta de <?= h($cara['vendedor']) ?>.</small>
<?php endif ?>
<details><summary>Comparar ofertas</summary>
<div class="dupla">
<?php foreach ($itens as $item): ?>
<div><strong><?= h($item['vendedor']) ?></strong><p><?= dinheiro($item['preco']) ?> · <?= medida($item) ?></p>
<p><?= dinheiro($item['unitario']) ?>/<?= $ref ?></p><small><?= retirada($item['retirada']) ?></small></div>
<?php endforeach ?>
</div></details>
</aside>
<?php else: ?><p class="nota">Uma banca disponível para este produto.</p><?php endif ?>
</section>
<?php endforeach ?>
</div>
<nav aria-label="Páginas">
<?php if ($pagina > 1): ?><a href="<?= linkPagina($pagina - 1) ?>">Anterior</a><?php endif ?>
<?php if ($feira['mais']): ?><a href="<?= linkPagina($pagina + 1) ?>">Próxima</a><?php endif ?>
</nav>
<?php endif ?>
</main>
</body></html>
