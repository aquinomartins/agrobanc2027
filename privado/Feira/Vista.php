<?php
declare(strict_types=1);

function urlOferta(array $o, ?string $par = null): string
{
    return 'loja.php?id=' . $o['banca'] . '&amp;oferta=' . $o['id'] . '&amp;detalhe=1&amp;rev=' . $o['revisao'] . ($par ? '&amp;par=' . $par : '') . '#oferta-' . $o['id'];
}

function inicialBanca(array $o): string
{
    return h(mb_substr($o['vendedor'], 0, 1));
}

function composicao(array $o): string
{
    return ['sem' => 'Sem açúcar adicionado', 'com' => 'Com açúcar adicionado',
        'nao_informado' => 'Açúcar não informado'][$o['acucar']] ?? '';
}

function mostrarAnalise(array $grupo): void
{
    $itens = $grupo['itens'];
    $a = $grupo['analise'];
    [$barata, $cara] = $itens[0]['id'] === $a['menor'] ? $itens : array_reverse($itens);
    $ref = h($barata['referencia']);
    $pct = $a['decimosPercentuais'];
?>
<div class="graficos">
<?php foreach (['unitario' => "Preço por $ref", 'total' => 'Total pelos pacotes', 'retirada' => 'Próxima retirada'] as $campo => $titulo): ?>
<div data-metrica="<?= $campo ?>" <?= $campo === 'unitario' ? '' : 'hidden' ?>>
<h4><?= $titulo ?></h4>
<?php foreach ($itens as $o): ?>
<div class="barra"><span><?= h($o['vendedor']) ?></span>
<?php if ($campo === 'retirada'): ?><strong><?= retirada($o['retirada']) ?></strong>
<?php elseif ($o[$campo] === null): ?><strong>Indisponível</strong>
<?php else: ?><meter aria-label="<?= $titulo ?> · <?= h($o['vendedor']) ?>" min="0" max="<?= max(1, ...array_column($itens, $campo)) ?>" value="<?= $o[$campo] ?>"></meter>
<strong><?= dinheiro($o[$campo]) ?></strong><?php endif ?></div>
<?php endforeach ?></div><?php endforeach ?></div>
<?php if (!$a['razao'][0]): ?><strong>Mesmo preço por <?= $ref ?>.</strong>
<?php elseif ($a['subcentavo']): ?><strong>A diferença por <?= $ref ?> é menor que um centavo.</strong>
<?php else: ?><strong><?= h($barata['vendedor']) ?> custa <?= dinheiro($a['economia']) ?> a menos por <?= $ref ?>.</strong>
<small><?= $pct ? str_replace('.', ',', (string)($pct / 10)) . '%' : 'Menos de 0,1%' ?> abaixo da oferta de <?= h($cara['vendedor']) ?>.</small>
<?php endif;
}

function mostrarRecado(array $o, int $posicao, ?DateTimeImmutable $dia): void
{
?>
<div class="fala pos<?= $posicao ?>"><b aria-hidden="true"><?= inicialBanca($o) ?></b>
<p><strong><?= h($o['vendedor']) ?></strong><?= h($o['recado']) ?>
<?php if ($dia): $hora = dataDaFeira($o['publicada']); ?>
<time class="hora-oferta" datetime="<?= $hora->format(DATE_ATOM) ?>"><?= $hora->format('Y-m-d') === $dia->format('Y-m-d')
    ? $hora->format('H:i') : h(diaDaConversa($hora) . ' · ' . $hora->format('H:i')) ?></time>
<?php endif ?></p></div>
<?php
}

function mostrarPar(array $grupo): void
{
    $itens = $grupo['itens'];
    $dupla = count($itens) === 2;
    $fixa = $grupo['fixa'] ?? null;
    $titulo = h($itens[0]['nome']);
    $link = 'index.php?comparar=' . $grupo['id'];
    $dia = dataDaFeira($grupo['publicada']);
    $colunas = $dupla && !$fixa;
?>
<section class="produto<?= $fixa && $dupla ? ' comparacao-oferta' : '' ?>" data-publicada="<?= h($grupo['publicada']) ?>" data-par="<?= $grupo['id'] ?>" data-contexto="<?= $grupo['contexto'] ?>"
 data-revisao="<?= $grupo['revisao'] ?>" data-token="<?= $grupo['token'] ?>">
<?php if (!$fixa): ?>
<time class="dia-feira" datetime="<?= $dia->format('Y-m-d') ?>"><?= h(diaDaConversa($dia)) ?></time>
<h2><?= $dupla ? '<a href="' . $link . '">' . $titulo . '</a>' : $titulo ?></h2><?php endif ?>
<small class="produto-contexto"><?= h(implode(' · ',array_filter([$itens[0]['categoria'] ?? '',$itens[0]['regiao']]))) ?></small>
<p class="estado-par" role="status"></p>
<?php if ($colunas): mostrarRecado($itens[0], 0, $dia); ?>
<div class="dupla-feira">
<?php endif ?>
<?php foreach ($itens as $i => $o): ?>
<?php if (!$colunas) mostrarRecado($o, $i, $fixa ? null : $dia); ?>
<article data-posicao="<?= $i + 1 ?>" data-oferta="<?= $o['id'] ?>" data-versao="<?= $o['revisao'] ?>" data-preco="<?= $o['preco'] ?>">
<div class="miniatura"><img width="96" height="96" alt="<?= $titulo ?>" src="foto.php?uso=capa&amp;id=<?= $o['id'] ?>" loading="lazy"></div>
<div class="dados"><strong><?= $titulo ?></strong><span><i aria-hidden="true"><?= inicialBanca($o) ?></i> <a data-banca-abrir href="loja.php?id=<?= $o['banca'] ?>"><?= h($o['vendedor']) ?></a></span>
<small class="composicao-oferta"><?= h(implode(' · ', array_filter([$o['embalagem'], composicao($o)]))) ?></small>
<small class="retirada-oferta">Retirada · <?= retirada($o['retirada']) ?></small></div>
<div class="preco"><?= dinheiro($o['preco']) ?><small><?= medida($o) ?></small></div>
<div class="acoes"><button type="button" data-salvar="<?= $o['id'] ?>" data-versao="<?= $o['revisao'] ?>" aria-pressed="false" aria-label="Salvar oferta de <?= h($o['vendedor']) ?>"><span aria-hidden="true" class="acao-favorito"></span></button>
<?php if (in_array($i + 1, $grupo['trocas'], true)): ?><button type="button" data-trocar aria-label="Trocar oferta de <?= h($o['vendedor']) ?>"><?= $fixa ? 'Trocar oferta' : '↻' ?></button><?php endif ?>
<a class="cta" data-abrir href="<?= urlOferta($o, $grupo['id']) ?>">Ver oferta</a></div>
</article>
<?php endforeach ?>
<?php if ($colunas): ?>
</div>
<?php mostrarRecado($itens[1], 1, $dia); endif ?>
<?php if ($dupla): ?>
<aside><?php if (!$fixa): ?><a class="analise-link" href="<?= $link ?>"><?php endif ?><h3>Análise do Agrobanc</h3>
<?php mostrarAnalise($grupo) ?><?php if (!$fixa): ?></a><?php endif ?>
<small class="criterio"><?php
$criterio = $grupo['criterio'];
if (str_starts_with($criterio, 'troca_')) {
    $nova = $itens[$grupo['posicaoTrocada'] - 1];
    echo h($nova['vendedor']) . ' permite retirada em ' . retirada($nova['retirada']) . '. A vantagem considera apenas esta dupla. ';
    $criterio = substr($criterio, 6);
}
echo match ($criterio) {
    'antecipacao_no_teto' => 'A seleção considera retirada antecipada com adicional de até 5%.',
    'preferencia_sabado' => 'A seleção prioriza a retirada no sábado.',
    default => 'A seleção considera o preço por ' . h($itens[0]['referencia']) . '.',
};
?></small>
<details class="referencia-par"><summary>Identificador da comparação</summary><?= $grupo['id'] ?></details></aside>
<?php else: ?><p class="nota">Uma banca disponível para este produto.</p><?php endif ?>
</section>
<?php
}

function mostrarDetalhe(array $par): void
{
    $itens = $par['itens'];
?>
<h1>Comparador de preços</h1><h2><?= h($itens[0]['nome']) ?></h2>
<div class="comparador" data-detalhe="<?= $par['id'] ?>">
<?php foreach ($itens as $o): ?><h3><i><?= inicialBanca($o) ?></i> <?= h($o['vendedor']) ?></h3><?php endforeach ?>
<?php foreach ($itens as $o): ?><div class="preco"><?= dinheiro($o['unitario']) ?><small>por <?= h($o['referencia']) ?></small></div><?php endforeach ?>
<?php foreach ($itens as $o): ?><div class="miniatura"><img src="foto.php?uso=capa&amp;id=<?= $o['id'] ?>" alt="<?= h($o['nome'] . ' · ' . $o['vendedor']) ?>"></div><?php endforeach ?>
<?php foreach ($itens as $i => $o): ?><p class="recado pos<?= $i ?>"><?= h($o['recado']) ?></p><?php endforeach ?>
<?php foreach ($itens as $o): ?><p><?= dinheiro($o['preco']) ?> · <?= medida($o) ?><br><?= h($o['embalagem'] . ' ' . composicao($o)) ?></p><?php endforeach ?>
<?php foreach ($itens as $o): ?><p>Total de <?= dinheiro($o['total']) ?> por <?= $o['pacotes'] ?> pacote(s). Mínimo de <?= $o['minimo'] ?>.</p><?php endforeach ?>
<?php foreach ($itens as $o): ?><p>Retirada · <?= retirada($o['retirada']) ?><br><?= h($o['ponto']) ?></p><?php endforeach ?>
<?php foreach ($itens as $i => $o): ?><a class="cta" href="<?= urlOferta($o, $par['id']) ?>" data-detalhe-pos="<?= $i+1 ?>">Ver oferta</a><?php endforeach ?>
</div>
<?php if ($par['analise']): ?><aside><h3>Análise do Agrobanc</h3><?php mostrarAnalise($par) ?></aside><?php endif;
}
