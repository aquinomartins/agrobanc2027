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
    if (array_key_exists('comparar', $_GET)) {
        $detalhe = $consulta->consultar(Entrada::id($_GET['comparar']), Entrada::sessao(false));
    } else {
        $feira = $consulta->buscar($filtros, Entrada::sessao(true));
    }
    $regioes = $consulta->regioes();
    $categorias = $consulta->categorias();
    $regiaoAtual = array_column($regioes, 'nome', 'id')[$filtros['regiao']] ?? (count($regioes) === 1 ? $regioes[0]['nome'] : 'Feiras locais');
    $campos = $filtros['busca'];
    $modo = $campos['ordem'];
    $pagina = $filtros['pagina'];
} catch (Falha $erro) {
    http_response_code($erro->status);
    $falhaFiltro = true;
    $desatualizada = isset($_GET['comparar']);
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
<title><?= isset($detalhe) ? 'Comparador de preços' : 'Feira de ofertas' ?> · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=8">
<script defer src="pessoal.js?v=2"></script>
<script defer src="retorno.js"></script>
<script defer src="feira.js?v=5"></script>
</head>
<body class="pagina-feira<?= isset($feira) ? ' com-barra-conversa' : '' ?>">
<header class="topo-feira"><div class="linha">
<a class="marca" href="index.php" aria-label="Agrobanc, início">
<svg viewBox="0 0 64 64" width="52" height="52" aria-hidden="true">
<path stroke="#eda914" stroke-width="3" stroke-linecap="round" d="M32 3v6M21 6l2 5M11 13l4 4M5 24l6 1M43 6l-2 5M53 13l-4 4M59 24l-6 1"/>
<path fill="#f8b829" d="M15 30a17 17 0 0 1 34 0Q32 25 15 30"/>
<path fill="#83b737" d="M2 34Q18 28 31 33Q19 38 12 48Q5 42 2 34M15 51Q30 30 60 30Q35 38 25 57Q20 56 15 51"/>
<path fill="#328044" d="M29 58Q40 38 62 33Q56 47 49 54Q39 60 29 58"/>
</svg><span>Agrobanc<small><?= isset($regiaoAtual) ? h($regiaoAtual) : 'Feiras locais' ?></small></span></a>
<nav class="atalhos" aria-label="Conta e favoritos">
<a class="camera" href="publicar.php" aria-label="Publicar produto"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="4"/></svg></a>
<details class="menu"><summary aria-label="Menu da feira">⋮</summary><div><a href="conta.php">Minha conta</a><a href="index.php#favoritos" data-painel>Favoritos</a></div></details></nav>
</div>
<?php if (isset($feira)): ?>
<div class="campo busca-fixa">
<button class="buscar-feira" type="submit" form="filtros-feira" name="ordem" value="<?= $campos['ordem'] ?>" aria-label="Buscar ofertas">
<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
</button>
<input type="search" form="filtros-feira" name="q" aria-label="Pesquisar ofertas" placeholder="Pesquisar ofertas" value="<?= h($campos['q']) ?>" maxlength="80">
</div>
<?php endif ?>
</header>
<main>
<p id="estado-feira" role="status"></p>
<details id="favoritos" class="colecao"><summary>Meus favoritos e bancas</summary><div data-colecao></div></details>
<?php if (isset($detalhe)): ?><a href="index.php" data-retomar-feira>← Voltar à feira</a>
<?php mostrarDetalhe($detalhe); else: ?>
<h1 class="apenas-leitor">Feira de ofertas</h1>
<?php if (isset($referencia)): ?>
<section class="vazio"><h2>Feira indisponível</h2><p>Tente novamente em instantes.</p>
<a href="">Tentar novamente</a> <small>Referência <?= $referencia ?></small></section>
<?php elseif (isset($falhaFiltro)): ?>
<section class="vazio"><h2><?= $desatualizada ? 'Comparação indisponível' : 'Confira os filtros' ?></h2><p><?= $desatualizada ? 'Volte à feira para consultar a dupla vigente.' : 'Informe a unidade junto da quantidade e confira os valores.' ?></p><a href="index.php">Voltar à feira</a></section>
<?php else: ?>
<form id="filtros-feira" class="busca" action="index.php">
<div class="rapidos" aria-label="Filtros rápidos"><button type="button" data-filtro="quantidade">Peso</button>
<button type="button" data-filtro="dia">Retirada</button><button type="button" data-filtro="precoMax">Preço</button></div>
<details class="filtros" <?= $campos['dia'] !== '0' || $campos['modalidade'] === 'entrega' || $campos['preferencia'] === 'sabado'
    || count(array_filter(array_intersect_key($campos, array_flip(['regiao','variedade','unidade','quantidade','precoMax','semAcucar'])))) ? 'open' : '' ?>>
<summary>Mais filtros e preferências</summary>
<div class="filtros-campos">
<label>Dia de retirada
<select name="dia" aria-label="Dia de retirada">
<?php foreach ([0 => 'Qualquer dia', 1 => 'Domingo', 2 => 'Segunda', 3 => 'Terça', 4 => 'Quarta', 5 => 'Quinta', 6 => 'Sexta', 7 => 'Sábado'] as $valor => $rotulo): ?>
<option value="<?= $valor ?>" <?= $valor === $filtros['dia'] ? 'selected' : '' ?>><?= $rotulo ?></option>
<?php endforeach ?>
</select></label>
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
<label class="metrica">Análise principal <select data-estatistica>
<option value="unitario">Preço unitário</option><option value="total">Total pelos pacotes</option><option value="retirada">Próxima retirada</option>
</select></label>
<div class="filtros-acoes"><button type="submit">Aplicar filtros</button><a href="index.php">Limpar filtros</a></div>
</details>
<div class="abas">
<?php foreach (['antecipar' => 'Recomendadas', 'preco' => 'Menor preço'] as $v => $nome): ?>
<button type="submit" name="ordem" value="<?= $v ?>" aria-pressed="<?= $v === $campos['ordem'] ? 'true' : 'false' ?>"><?= $nome ?></button>
<?php endforeach ?>
</div>
<?php if ($categorias): ?>
<nav class="categorias-feira" aria-label="Categorias">
<?php foreach ([['id'=>'','nome'=>'Todas'],...$categorias] as $categoria): ?>
<button type="submit" name="categoria" value="<?= $categoria['id'] ?>" aria-pressed="<?= $categoria['id'] === $filtros['categoria'] ? 'true' : 'false' ?>"><?= h($categoria['nome']) ?></button>
<?php endforeach ?>
</nav>
<?php endif ?>
<input type="hidden" name="categoriaBase" value="<?= h($filtros['categoria']) ?>">
<input type="hidden" name="ordemBase" value="<?= h($campos['ordem']) ?>">
</form>

<p class="nota nota-ordenacao"><?= $modo === 'preco' ? 'Menor preço por kg, litro ou dúzia em bancas diferentes.'
    : ($filtros['modo'] === 'sabado' ? 'Sábado tem prioridade. Outros dias continuam elegíveis.'
        : 'Primeiro o menor preço por unidade. A segunda opção prioriza retirada mais cedo por até 5% a mais.') ?></p>
<?php if ($feira['mais']): ?>
<nav class="navegacao-conversa" aria-label="Ofertas mais antigas"><a href="<?= linkPagina($pagina + 1, $campos) ?>">Ofertas mais antigas</a></nav>
<?php endif ?>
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
<?php
usort($feira['pendentes'], static fn(array $a, array $b) => $a['publicada'] <=> $b['publicada']);
$diaAnterior = '';
foreach ($feira['pendentes'] as $item):
    $publicada = dataDaFeira($item['publicada']);
    $dia = $publicada->format('Y-m-d');
    if ($dia !== $diaAnterior):
        $diaAnterior = $dia;
?>
<time class="dia-feira" datetime="<?= $dia ?>"><?= h(diaDaConversa($publicada)) ?></time>
<?php endif ?>
<p class="oferta-entrega"><a href="loja.php?id=<?= $item['banca'] ?>#oferta-<?= $item['id'] ?>"><?= h($item['vendedor'] . ' · ' . $item['nome']) ?></a>
· <?= dinheiro($item['preco']) ?> por pacote · <?= $item['pacotes'] ?> pacote(s) · Frete a combinar<time class="hora-oferta" datetime="<?= $publicada->format(DATE_ATOM) ?>"><?= $publicada->format('H:i') ?></time></p>
<?php endforeach ?>
</section>
<?php endif ?>
<div class="grade grade-feira">
<?php
usort($feira['pares'], static fn(array $a, array $b) => $a['publicada'] <=> $b['publicada']);
foreach ($feira['pares'] as $grupo) {
    mostrarPar($grupo);
}
?>
</div>
<?php if ($pagina > 1): ?>
<nav class="navegacao-conversa" aria-label="Ofertas mais recentes"><a href="<?= linkPagina($pagina - 1, $campos) ?>">Ofertas mais recentes</a></nav>
<?php endif ?>
<?php endif; endif ?>
</main>
<?php if (isset($feira)): ?>
<footer class="barra-conversa" aria-label="Ferramentas da conversa">
<div class="barra-conversa-linha">
<div class="mensagem-previa">
<button type="button" disabled aria-label="Emoji">
<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="8.5"/><path d="M8.5 13.5q3.5 4 7 0M9 9.5h.1m5.8 0h.1"/></svg>
</button>
<input type="text" disabled aria-label="Mensagem" placeholder="Mensagem">
<button type="button" disabled aria-label="Anexar arquivo">
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M9 13.5l5.5-5.5a2 2 0 0 1 2.8 2.8l-7.5 7.5a3.5 3.5 0 0 1-5-5l7.7-7.7a5 5 0 0 1 7 7l-6.9 6.9"/></svg>
</button>
<button type="button" disabled aria-label="Câmera">
<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 7h3l2-3h4l2 3h3a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V9a2 2 0 0 1 2-2Z"/><circle cx="12" cy="13" r="3.5"/></svg>
</button>
</div>
<button type="button" class="audio-previa" disabled aria-label="Microfone">
<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="12" rx="3"/><path d="M5 11v1a7 7 0 0 0 14 0v-1M12 19v3m-3 0h6"/></svg>
</button>
</div>
</footer>
<?php endif ?>
</body></html>
