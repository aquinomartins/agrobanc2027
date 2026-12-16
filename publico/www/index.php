<?php
declare(strict_types=1);

use Agrobanc\Feira\{Entrada, Filtros};
use Agrobanc\Http\Falha;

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
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}
try {
    $pasta = realpath(require __DIR__ . '/ligacao.php');
    $web = realpath($_SERVER['DOCUMENT_ROOT']);
    if (!$pasta || !$web || str_starts_with($pasta . '/', $web . '/')) {
        throw new RuntimeException();
    }
    require_once $pasta . '/Feira/iniciar.php';
    $filtros = Filtros::ler($_GET);
    $consulta = abrirComparacoes(__DIR__ . '/ligacao.php');
    $feira = $consulta->buscar($filtros, Entrada::sessao(true));
    $regioes = $consulta->regioes();
    $regiaoAtual = array_column($regioes, 'nome', 'id')[$filtros['regiao']] ?? (count($regioes) === 1 ? $regioes[0]['nome'] : 'Feiras locais');
    $campos = $filtros['busca'];
    $modo = $campos['ordem'];
    $pagina = $filtros['pagina'];
} catch (Falha $erro) {
    http_response_code($erro->status);
    $falhaFiltro = true;
} catch (Throwable $erro) {
    http_response_code(503);
    $referencia = bin2hex(random_bytes(8));
    error_log("Agrobanc feira $referencia " . get_class($erro));
}

function linkPagina(int $n, array $campos): string
{
    $campos['pagina'] = $n;
    return h('?' . http_build_query($campos));
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#07543f">
<title>Feira de ofertas · Agrobanc</title>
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
</svg><span>Agrobanc<small><?= isset($regiaoAtual) ? h($regiaoAtual) : 'Feiras locais' ?></small></span></a>
<a class="conta-link" href="conta.php">Minha conta</a>
</div></header>
<main>
<h1>Feira de ofertas</h1>
<p class="sub">As melhores ofertas reunidas num só lugar!</p>
<?php if (isset($referencia)): ?>
<section class="vazio"><h2>Feira indisponível</h2><p>Tente novamente em instantes.</p>
<small>Referência <?= $referencia ?></small></section>
<?php elseif (isset($falhaFiltro)): ?>
<section class="vazio"><h2>Confira os filtros</h2><p>Informe a unidade junto da quantidade e confira os valores.</p><a href="index.php">Voltar à feira</a></section>
<?php else: ?>
<form class="busca" action="index.php">
<label class="campo"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
<input type="search" name="q" aria-label="Pesquisar ofertas" placeholder="Pesquisar ofertas" value="<?= h($campos['q']) ?>" maxlength="80"></label>
<select name="dia" aria-label="Dia de retirada">
<?php foreach ([0 => 'Qualquer dia', 1 => 'Domingo', 2 => 'Segunda', 3 => 'Terça', 4 => 'Quarta', 5 => 'Quinta', 6 => 'Sexta', 7 => 'Sábado'] as $valor => $rotulo): ?>
<option value="<?= $valor ?>" <?= $valor === $filtros['dia'] ? 'selected' : '' ?>><?= $rotulo ?></option>
<?php endforeach ?>
</select>
<button type="submit" name="ordem" value="<?= $modo ?>">Buscar</button>
<details class="filtros" <?= count(array_filter(array_intersect_key($campos, array_flip(['regiao','variedade','unidade','quantidade','precoMax','semAcucar'])))) || $filtros['modalidade'] !== 'retirada' || $campos['preferencia'] !== 'antecipar' ? 'open' : '' ?>>
<summary>Mais filtros</summary>
<div class="filtros-campos">
<label>Região
<select name="regiao"><option value="">Todas as regiões</option>
<?php foreach ($regioes as $r): ?>
<option value="<?= $r['id'] ?>" <?= $r['id'] === $filtros['regiao'] ? 'selected' : '' ?>><?= h($r['nome']) ?></option>
<?php endforeach ?>
</select></label>
<label>Variedade exata<input name="variedade" maxlength="80" value="<?= h($campos['variedade']) ?>" placeholder="Ex. Williams"></label>
<label>Unidade
<select name="unidade">
<?php foreach (['' => 'Todas', 'g' => 'Gramas (g)', 'ml' => 'Mililitros (ml)', 'un' => 'Unidades (un.)'] as $u => $legenda): ?>
<option value="<?= $u ?>" <?= $u === $filtros['unidade'] ? 'selected' : '' ?>><?= $legenda ?></option>
<?php endforeach ?>
</select></label>
<label>Quantidade desejada<input name="quantidade" type="number" min="1" max="999999" value="<?= h($campos['quantidade']) ?>"></label>
<label>Preço máximo por pacote (R$)<input name="precoMax" inputmode="decimal" maxlength="10" value="<?= h($campos['precoMax']) ?>"></label>
<label>Modalidade<select name="modalidade">
<option value="retirada">Retirada</option>
<option value="entrega" <?= $filtros['modalidade'] === 'entrega' ? 'selected' : '' ?>>Entrega a combinar</option>
</select></label>
<label>Preferência para Recomendadas<select name="preferencia">
<option value="antecipar">Retirar mais cedo</option>
<option value="sabado" <?= $campos['preferencia'] === 'sabado' ? 'selected' : '' ?>>Preferir sábado</option>
</select></label>
<label class="filtro-opcao"><input type="checkbox" name="semAcucar" value="1" <?= $filtros['semAcucar'] ? 'checked' : '' ?>> Exigir sem açúcar adicionado</label>
</div>
<a href="index.php">Limpar filtros</a>
</details>
<div class="abas">
<?php foreach (['antecipar' => 'Recomendadas', 'preco' => 'Menor preço'] as $v => $nome): ?>
<button type="submit" name="ordem" value="<?= $v ?>" aria-pressed="<?= $v === $modo ? 'true' : 'false' ?>"><?= $nome ?></button>
<?php endforeach ?>
</div>
</form>
<p class="nota"><?= $modo === 'preco' ? 'Menor preço por kg, litro ou dúzia em bancas diferentes.'
    : ($filtros['modo'] === 'sabado' ? 'Sábado tem prioridade. Outros dias continuam elegíveis.'
        : 'Primeiro o menor preço por unidade. A segunda opção prioriza retirada mais cedo por até 5% a mais.') ?></p>
<?php if (!$feira['pares'] && !$feira['pendentes']): ?>
<section class="vazio">
<?php if ($pagina > 1 || $_GET): ?>
<h2><?= $feira['mais'] ? 'Nenhuma oferta nesta página' : 'Nenhuma oferta encontrada' ?></h2><a href="index.php">Limpar filtros</a>
<?php else: ?>
<h2>Ainda não há ofertas disponíveis</h2><p>As ofertas aparecerão aqui quando as bancas abrirem a retirada.</p>
<?php endif ?>
</section>
<?php endif ?>
<?php if ($feira['pendentes']): ?>
<section class="vazio"><h2>Ofertas com entrega a combinar</h2>
<p>O valor do frete depende de cotação.</p>
<?php foreach ($feira['pendentes'] as $item): ?>
<p><a href="loja.php?id=<?= $item['banca'] ?>#oferta-<?= $item['id'] ?>"><?= h($item['vendedor'] . ' · ' . $item['nome']) ?></a>
· <?= dinheiro($item['preco']) ?> por pacote · <?= $item['pacotes'] ?> pacote(s) · Frete a combinar</p>
<?php endforeach ?>
</section>
<?php endif ?>
<div class="grade">
<?php foreach ($feira['pares'] as $grupo):
    $itens = $grupo['itens'];
    $a = $grupo['analise'];
    $titulo = h($itens[0]['nome']);
    $ref = $itens[0]['referencia'];
?>
<section class="produto" data-par="<?= $grupo['id'] ?>">
<h2><?= $titulo ?></h2><small class="produto-contexto"><?= h($itens[0]['variedade'] . ' · ' . $itens[0]['regiao']) ?></small>
<p class="estado-par" role="status"></p>
<?php foreach ($itens as $i => $item):
    $loja = h($item['vendedor']);
    $foto = 'foto.php?uso=capa&amp;id=' . $item['id'];
?>
<div class="fala pos<?= $i ?>"><b aria-hidden="true"><?= h(preg_replace('/^(.).*$/us', '$1', $item['vendedor'])) ?></b>
<p><strong><?= $loja ?></strong><?= h($item['recado']) ?></p></div>
<article data-posicao="<?= $i + 1 ?>">
<?php if ($item['capa']): ?>
<img width="88" height="88" alt="<?= $titulo ?>" src="<?= $foto ?>" loading="lazy">
<?php endif ?>
<div class="dados"><strong><?= $titulo ?></strong><span><a href="loja.php?id=<?= $item['banca'] ?>#oferta-<?= $item['id'] ?>"><?= $loja ?></a></span>
<small>Retirada · <?= retirada($item['retirada']) ?></small></div>
<div class="preco"><?= dinheiro($item['preco']) ?><small><?= medida($item) ?></small></div>
<details data-verifica><summary>Ver oferta</summary>
<p><?= dinheiro($item['unitario']) ?> por <?= $ref ?> · Mínimo de <?= $item['minimo'] ?> <?= $item['minimo'] === 1 ? 'pacote' : 'pacotes' ?></p>
<p><?= h($item['embalagem']) ?><?= $item['acucar'] === 'sem' ? ' · Sem açúcar adicionado' : ($item['acucar'] === 'com' ? ' · Com açúcar adicionado' : ($item['acucar'] === 'nao_informado' ? ' · Açúcar não informado' : '')) ?></p>
<p>Desembolso de <strong><?= dinheiro($item['total']) ?></strong> por <?= $item['pacotes'] ?> pacote(s), com retirada em <?= h($item['ponto']) ?>.</p>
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
<?php elseif ($a['subcentavo']): ?>
<strong>A diferença por <?= $ref ?> é menor que um centavo.</strong>
<?php else: ?>
<strong><?= h($barata['vendedor']) ?> custa <?= dinheiro($a['economia']) ?> a menos por <?= $ref ?>.</strong>
<small><?= $pct ? str_replace('.', ',', (string)($pct / 10)) . '%' : 'Menos de 0,1%' ?> abaixo da oferta de <?= h($cara['vendedor']) ?>.</small>
<?php endif ?>
<details data-verifica><summary>Comparar ofertas</summary>
<div class="dupla">
<?php foreach ($itens as $item): ?>
<div><strong><?= h($item['vendedor']) ?></strong><p><?= dinheiro($item['preco']) ?> · <?= medida($item) ?></p>
<p><?= dinheiro($item['unitario']) ?>/<?= $ref ?></p>
<p><?= dinheiro($item['total']) ?> por <?= $item['pacotes'] ?> pacote(s)</p><small><?= retirada($item['retirada']) ?></small></div>
<?php endforeach ?>
</div></details>
<small><?= [
    'antecipacao_no_teto' => 'A segunda oferta permite retirada antes, dentro do teto de 5%.',
    'preferencia_sabado' => 'A seleção prioriza a retirada no sábado.',
    'preco_unitario' => 'O par foi selecionado pelo menor preço por unidade de referência.',
][$grupo['criterio']] ?></small>
<small class="referencia-par">Comparação <?= $grupo['id'] ?></small>
</aside>
<?php else: ?><p class="nota">Uma banca disponível para este produto.</p><?php endif ?>
</section>
<?php endforeach ?>
</div>
<nav aria-label="Páginas">
<?php if ($pagina > 1): ?><a href="<?= linkPagina($pagina - 1, $campos) ?>">Anterior</a><?php endif ?>
<?php if ($feira['mais']): ?><a href="<?= linkPagina($pagina + 1, $campos) ?>">Próxima</a><?php endif ?>
</nav>
<?php endif ?>
</main>
</body></html>
