<?php
declare(strict_types=1);

use Agrobanc\Feira\Entrada;
use Agrobanc\Http\Falha;

ini_set('display_errors', '0');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; object-src 'none'; base-uri 'none'");
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');

if (($_SERVER['HTTPS'] ?? '') !== 'on' || !in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
    http_response_code(403);
    exit;
}
$id = $_GET['id'] ?? '';
$selecionada = $_GET['oferta'] ?? '';
if (!is_string($selecionada) || !preg_match('/^[A-F0-9]{32}$/D', $selecionada)) {
    $selecionada = '';
}
$par = $_GET['par'] ?? '';
$parValido = is_string($par) && preg_match('/^[a-f0-9]{64}$/D', $par);
$titulo = 'Banca indisponível';
$loja = null;
$detalhe = ($_GET['detalhe'] ?? '') === '1' && $selecionada !== '';
$semelhantes = null;
$comparacaoMudou = false;
if (!is_string($id) || !preg_match('/^[a-f0-9]{32}$/iD', $id)) {
    http_response_code(404);
} else {
    try {
        $privado = realpath(require __DIR__ . '/ligacao.php');
        $web = realpath($_SERVER['DOCUMENT_ROOT']);
        if (!$privado || !$web || str_starts_with($privado . '/', $web . '/')) {
            throw new RuntimeException();
        }
        require_once $privado . '/Feira/iniciar.php';
        $loja = abrirFeira(__DIR__ . '/ligacao.php')->loja($id, $selecionada);
        if ($loja) {
            $titulo = h($loja['nome']);
            if ($selecionada && $parValido && $_SERVER['REQUEST_METHOD'] === 'GET') {
                try {
                    abrirComparacoes(__DIR__ . '/ligacao.php')->registrarAbertura($par, Entrada::sessao(false), $selecionada);
                } catch (Falha $erro) {
                    $parValido = false;
                    $comparacaoMudou = true;
                } catch (Throwable $erro) {
                    $parValido = false;
                    error_log('Agrobanc abertura da oferta ' . get_class($erro));
                }
            }
            if ($detalhe) {
                $loja['ofertas'] = array_values(array_filter($loja['ofertas'],static fn(array $o) => $o['id'] === $selecionada));
                if ($loja['ofertas'] && $_SERVER['REQUEST_METHOD'] === 'GET') {
                    try {
                        $semelhantes = abrirComparacoes(__DIR__ . '/ligacao.php')->compararOferta($selecionada,Entrada::sessao(true));
                    } catch (Throwable $erro) {
                        error_log('Agrobanc comparação da oferta ' . get_class($erro));
                    }
                }
            }
        } else {
            http_response_code(404);
        }
    } catch (Falha $erro) {
        http_response_code($erro->status);
    } catch (Throwable $erro) {
        http_response_code(503);
    }
}
require_once __DIR__ . '/interface.php';
?>
<!doctype html>
<html lang="pt-BR">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= $titulo ?> · Agrobanc</title>
<link rel="stylesheet" href="feira.css?v=12">
<link rel="stylesheet" href="bancas.css">
<script defer src="rede.js?v=1"></script>
<script defer src="retorno.js?v=2"></script>
<script defer src="pessoal.js?v=4"></script>
<?php if ($detalhe): ?><script defer src="feira.js?v=7"></script><?php endif ?>
</head>
<body class="aplicacao">
<?php cabecalhoAgrobanc('loja'); ?>
<main><p id="estado-feira" role="status"></p>
<section class="loja-titulo">
<?php if ($loja && $loja['avatar']): ?>
<img src="foto.php?uso=avatar&amp;id=<?= $id ?>" width="80" height="80" alt="">
<?php elseif ($loja): ?><span class="avatar-loja" aria-hidden="true"><?= h(mb_substr($loja['nome'],0,1)) ?></span>
<?php endif ?>
<div><h1><?= $titulo ?></h1>
<?php if ($loja): ?><p><?= h($loja['regiao']) ?></p><button type="button" data-seguir="<?= strtoupper($id) ?>" aria-pressed="false">Acompanhar banca</button><?php endif ?></div>
</section>
<?php if ($loja): ?>
<?php if ($detalhe): ?><p><a href="loja.php?id=<?= $id ?>">Ver todas as ofertas de <?= $titulo ?></a></p>
<?php elseif (!$loja['ofertas']): ?><p>Esta banca não tem ofertas disponíveis.</p><?php endif ?>
<?php if ($comparacaoMudou): ?><p role="status">As condições da comparação mudaram. Confira a oferta atualizada nesta página.</p><?php endif ?>
<?php if ($selecionada && !in_array($selecionada, array_column($loja['ofertas'], 'id'), true)): ?><p>Oferta selecionada indisponível.</p><?php endif ?>
<div class="grade">
<?php foreach (array_slice($loja['ofertas'], 0, 50) as $o): ?>
<article class="loja-oferta" id="oferta-<?= $o['id'] ?>">
<?php if ($selecionada === $o['id'] && isset($_GET['rev']) && (string)$o['revisao'] !== $_GET['rev']): ?><p role="status">Esta oferta foi revisada. Confira os valores e a retirada atuais.</p><?php endif ?>
<div class="fala"><b><?= inicialBanca($o) ?></b><p><strong><?= $titulo ?></strong><?= h($o['recado']) ?></p></div>
<div class="loja-fotos">
<img src="foto.php?uso=capa&amp;id=<?= $o['id'] ?>" alt="<?= h($o['nome']) ?>" loading="lazy">
<?php if ($o['segunda']): ?>
<img src="foto.php?uso=segunda&amp;id=<?= $o['id'] ?>" alt="Outra foto de <?= h($o['nome']) ?>" loading="lazy">
<?php endif ?>
</div>
<h2><?= h($o['nome']) ?> · <?= dinheiro($o['preco']) ?></h2>
<p><?= h($o['variedade'] . ' · ' . $o['embalagem']) ?> · <?= medida($o) ?></p>
<?php if ($o['acucar'] === 'sem' || $o['acucar'] === 'com'): ?>
<p><?= $o['acucar'] === 'sem' ? 'Sem açúcar adicionado' : 'Com açúcar adicionado' ?></p>
<?php endif ?>
<p>Mínimo de <?= $o['minimo'] ?> pacote(s).</p>
<button type="button" data-salvar="<?= $o['id'] ?>" data-versao="<?= $o['revisao'] ?>" aria-pressed="false" aria-label="Salvar oferta de <?= h($o['vendedor']) ?>"><span aria-hidden="true" class="acao-favorito"></span></button>
<p><strong>Retirada</strong> <?= h($o['ponto']) ?> · <?= retirada($o['retirada']) ?> a <?= retirada($o['ate']) ?></p>
<p><strong>Prazo do pedido</strong> <?= retirada($o['limite']) ?></p>
<?php if ($o['modalidade'] === 'entrega_a_combinar'): ?><p>Entrega a combinar, com cotação pendente.</p><?php endif ?>
<div class="acoes-loja">
<a <?= $o['compra_direta'] ? '' : 'class="cta"' ?> href="atendimento.php?oferta=<?= $o['id'] ?>">Conversar com <?= $titulo ?></a>
<a <?= $o['compra_direta'] ? 'class="cta"' : '' ?> href="atendimento.php?cotacao=1&amp;oferta=<?= $o['id'] ?>&amp;rev=<?= $o['revisao'] ?>&amp;loja=<?= $o['banca'] ?><?= $parValido && $selecionada === $o['id'] ? '&amp;par=' . $par : '' ?>"><?= $o['compra_direta'] ? 'Comprar para retirada' : 'Calcular cotação' ?></a>
<?php if ($detalhe): ?><a href="#titulo-semelhantes">Comparar ofertas semelhantes</a>
<?php else: ?><a href="<?= urlOferta($o) ?>">Ver detalhes e comparar</a><?php endif ?>
</div>
</article>
<?php endforeach ?>
</div>
<?php if ($detalhe && $loja['ofertas']): ?>
<section class="ofertas-semelhantes" aria-labelledby="titulo-semelhantes">
<h2 id="titulo-semelhantes">Ofertas semelhantes</h2>
<?php if ($semelhantes): ?>
<?php if ($semelhantes['trocas']): ?><p>Troque a outra oferta e mantenha este produto na comparação.</p><?php endif ?>
<?php mostrarPar($semelhantes); ?>
<?php else: ?><p>Para comparar, é preciso haver outra banca com o mesmo produto na região e com a mesma unidade e variedade.</p>
<a href="<?= urlPublicarMesmoProduto($loja['ofertas'][0]) ?>">Anunciar este produto</a>
<a href="index.php?<?= h(http_build_query(['q'=>$loja['ofertas'][0]['nome'],'regiao'=>$loja['ofertas'][0]['regiao_id']])) ?>">Pesquisar na feira</a><?php endif ?>
</section>
<?php endif ?>
<?php if (count($loja['ofertas']) > 50): ?><p>Use a busca da feira para consultar mais ofertas.</p><?php endif ?>
<?php else: ?><p><a href="index.php">Consultar a feira</a></p><?php endif ?>
</main>
<?php rodapeAgrobanc('loja'); ?>
</body></html>
