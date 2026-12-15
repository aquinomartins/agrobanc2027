<?php
declare(strict_types=1);

use Agrobanc\Nucleo\{Motor, Politica, Tipo, Precos, Exato};

$tempo = new DateTimeImmutable('2026-12-14T12:00:00Z');
$segundos = $tempo->getTimestamp();
$motorE05 = new Motor([new Politica('feira', 0, 253402300799, 1000, 0)]);
$porUnidade = ['unidade' => 'g', 'conteudo' => 1000, 'preco' => 2000, 'produto' => 'acai', 'demanda' => 1000,
    'minimo' => 1, 'saldo' => 10, 'encargos' => 0, 'variedade' => 'açaí', 'acucar' => 'sem', 'revisao' => 1,
    'modalidade' => 'retirada', 'regiao_id' => 'feira', 'limite' => $segundos + 86400, 'publicavel' => true];
$base = ['id' => 'a', 'banca' => 'A', 'lote' => 'L1', 'retirada' => $segundos + 172800] + $porUnidade;
$normal = ['id' => 'b', 'banca' => 'B', 'lote' => 'L2', 'preco' => 2100, 'retirada' => $base['retirada']] + $porUnidade;
$cedo = ['id' => 'c', 'banca' => 'C', 'lote' => 'L3', 'preco' => 2200, 'retirada' => $segundos + 90000] + $porUnidade;
$ordenar = static fn(array $ofertas, string $modo = 'antecipar', string $semente = 'fixa') =>
    $motorE05->pedir(Tipo::Ordenacao, 'publico', 'feira', 1, $tempo, compact('modo', 'ofertas'), false, $semente);
conferir($ordenar([$base, $normal, $cedo])->valores['ordem'] === ['a', 'c'], 'T27 teto exato');
$cedo['preco']++;
conferir($ordenar([$base, $normal, $cedo])->valores['ordem'] === ['a', 'b'], 'T27 um centavo após o teto');
$cedo['preco'] = 2200;
conferir($ordenar([$base, $normal, $cedo], 'preco')->valores['ordem'] === ['a', 'b'], 'ignorar preferência em menor preço');
$duplicada = ['id' => 'a2', 'preco' => 1999] + $base;
conferir($ordenar([$base, $duplicada, $normal], 'preco')->valores['ordem'] === ['a2', 'b'],
    'republicação no mesmo lote não ocupa segundo cartão');
$restricoes = ['regiao' => 'feira', 'variedade' => '', 'unidade' => 'g', 'dia' => 0,
    'semAcucar' => true, 'precoMax' => 0, 'modalidade' => 'retirada'];
foreach ([
    ['conteudo' => 0, 'espera' => 'medida_ou_variedade_ausente'],
    ['unidade' => 'un', 'espera' => 'dimensao_incompativel'],
    ['acucar' => 'nao_informado', 'espera' => 'acucar_desconhecido'],
    ['publicavel' => false, 'espera' => 'fora_da_janela'],
    ['limite' => $segundos, 'espera' => 'fora_da_janela'],
] as $erroOferta) {
    $espera = $erroOferta['espera'];
    unset($erroOferta['espera']);
    $d = $motorE05->pedir(Tipo::Elegibilidade, 'publico', 'feira', 1, $tempo,
        ['oferta' => $erroOferta + $base, 'restricoes' => $restricoes]);
    conferir(!$d->permitida && $d->motivo === $espera, 'D03 ' . $espera);
}
$normal['preco'] = 1000;
$normal['conteudo'] = 500;
$empate = $ordenar([$normal, $base], 'preco');
conferir($empate->valores['analise']['razao'][0] === 0, 'T08 mesmo preço por kg');
$normal = ['preco' => 2000] + $normal;
$normal['conteudo'] = 1000;
$primeiros = [];
for ($i = 0; $i < 32; $i++) {
    $d = $ordenar([$normal, $base, $cedo], 'preco', "sessao$i");
    conferir(!in_array('c', $d->valores['ordem'], true), 'alternância não desloca melhor preço');
    $primeiros[$d->valores['ordem'][0]] = true;
    $segundaDaBanca = ['id' => 'a0', 'lote' => 'l-extra'] + $base;
    $alternativa = $ordenar([$normal, $base, $cedo, $segundaDaBanca], 'preco', "sessao$i");
    conferir(($alternativa->valores['ordem'][0] === 'b') === ($d->valores['ordem'][0] === 'b'),
        'anúncios extras não aumentam a vez da mesma banca');
}
conferir(count($primeiros) === 2, 'R12 alternância entre opções equivalentes');
$repetir = $ordenar([$normal, $base], 'preco', 'a');
$lembrar = ['modo' => 'preco', 'ofertas' => [$normal, $base]];
conferir(Motor::reproduzir($motorE05->memoria($repetir, $lembrar), $repetir->id)->valores === $repetir->valores,
    'semente reproduz exatamente o desempate');
conferir(Exato::compararRazoes(PHP_INT_MAX - 1, PHP_INT_MAX, 1, 1) === -1, 'comparação sem multiplicação');
echo "OK · E05 · D03, fronteira exata, grandeza, deduplicação e alternância em equivalentes.\n";
