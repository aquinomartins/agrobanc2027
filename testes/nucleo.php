<?php
declare(strict_types=1);

use Agrobanc\Nucleo\{Motor, Politica, Tipo, Exato};

require __DIR__ . '/cenarios.php';
$demo = demonstrar();
foreach ($demo['peras'] as $teto => $modos) {
    conferir($modos['antecipar']['ordem'] === ['Rita', $teto < 870 ? 'João' : 'Ana'], "teto $teto");
    conferir($modos['preco']['ordem'] === ['Rita', 'João'], 'ordenação independente do teto');
}
conferir($demo['peras'][870]['antecipar']['analise']['decimosPercentuais'] === 80, 'economia sobre o maior');
foreach ([100 => 3000, 39 => 10015, 40 => 9900] as $bonus => $esperado) {
    $r = $demo['incentivos'][$bonus];
    conferir($r['a']['resultado'] === 10000 && $r['b']['resultado'] === $esperado && $r['maximo'] === 39, 'resultado');
    conferir(($r['triagem'] === 'enviar à revisão') === ($bonus === 39), 'triagem');
}
conferir($demo['incentivos'][100]['minimo'] === 150 && $demo['incentivos'][100]['coberto'] === 120, 'volume');
$ativa = new Politica('feira', 1, 2000000000, 500, 100);
$motor = new Motor([$ativa]);
$data = new DateTimeImmutable('2026-12-14 12:00:00', new DateTimeZone('UTC'));
$sim = fn(Tipo $tipo, array $f) => $motor->pedir($tipo, 'teste', 'feira', 1, $data, $f, true);
$f = peras('antecipar');
$d = $sim(Tipo::Ordenacao, $f);
$memoria = $motor->memoria($d, $f);
$f['ofertas'][0]['preco'] = 4100;
conferir($d->id !== $sim(Tipo::Ordenacao, $f)->id && Motor::reproduzir($memoria, $d->id) == $d, 'histórico');
recusar(fn() => Motor::reproduzir(str_replace('2300', '4000', $memoria), $d->id), DomainException::class);
recusar(fn() => Motor::reproduzir('{}', $d->id), DomainException::class);
recusar(fn() => new Motor([$ativa, $ativa]), DomainException::class);
recusar(fn() => Motor::validarGrafo(['D04' => ['D05'], 'D05' => ['D04']]), DomainException::class);
recusar(fn() => $ativa->clonar(10001, 0), DomainException::class);
recusar(fn() => $motor->pedir(Tipo::Preco, 'x', 'feira', 1, new DateTimeImmutable('@2000000000'), []), DomainException::class);
recusar(fn() => (new Motor([$ativa->clonar(20, 0)]))->pedir(Tipo::Preco, 'x', 'feira', 1, $data, []), DomainException::class);
recusar(fn() => Exato::divisao(1, 0), DomainException::class);
recusar(fn() => Exato::produto(PHP_INT_MAX, 2), OverflowException::class);
foreach (Tipo::cases() as $tipo) {
    if (!in_array($tipo, [Tipo::Preco, Tipo::Ordenacao], true)) {
        conferir(!$motor->pedir($tipo, 'x', 'feira', 1, $data, [])->permitida, 'efeitos bloqueados');
    }
}
$o = ['conteudo' => 600, 'preco' => 1200, 'demanda' => 1000] + $f['ofertas'][0];
$p = $sim(Tipo::Preco, $o)->valores;
conferir($p['unitario'] === 2000 && $p['pacotes'] === 2 && $p['total'] === 2400, 'desembolso');
conferir($sim(Tipo::Preco, ['encargos' => null] + $o)->valores['total'] === null, 'frete ausente');
conferir($sim(Tipo::Preco, ['saldo' => 1] + $o)->valores['total'] === null, 'estoque insuficiente');
$f['ofertas'][0]['preco'] = 2400;
$f["modo"] = "preco";
conferir($sim(Tipo::Ordenacao, $f)->valores['analise']['economia'] === 0, 'empate');
$c = ['produtos' => 50, 'elegivel' => true, 'pagador' => 'plataforma', 'verba' => 500, 'comprometido' => 300, 'gastoLiquido' => 150];
conferir($sim(Tipo::Incentivo, $c)->valores['beneficio'] === 50, 'limite sobre produtos');
conferir($sim(Tipo::Incentivo, ['verba' => 499] + $c)->valores['motivo'] === 'recotar', 'verba insuficiente');
$e = economia();
unset($e['candidata']['variavel']);
conferir($sim(Tipo::Resultado, $e)->valores['triagem'] === 'inconclusiva', 'custo ausente');
$e['candidata']['variavel'] = 0;
$e['candidata']['pedidos'][] = $e['candidata']['pedidos'][6];
conferir($sim(Tipo::Resultado, $e)->valores['b']['cumpridos'] === 115, 'zero explícito e deduplicação');
$e['candidata']['pedidos'][7]['observado'] = 26;
conferir($sim(Tipo::Resultado, $e)->valores['b']['pendentes'] === 1, 'corte');
$e['compradores'] = [];
conferir($sim(Tipo::Resultado, $e)->valores['b']['compradores'] === null, 'sem base');
echo "OK · E02 · versões, reprodução, limites, coortes, incentivos e precisão.\n";
$antes = $ativa->versao();
$rascunho = $ativa->clonar(1000, 30);
conferir($ativa->versao() === $antes && $rascunho->versao() !== $antes, 'rascunho independente');
$nova = new Politica('feira', 2000000000, 2000000200, 700, 0);
$virada = (new Motor([$ativa, $nova]))->pedir(Tipo::Preco, 'teste', 'feira', 1, new DateTimeImmutable('@2000000000'), $o);
conferir($virada->contexto->politica === $nova->versao(), 'vigência semiaberta');
$copias = peras('preco');
$copias['ofertas'][1]['banca'] = 'Rita';
conferir($sim(Tipo::Ordenacao, $copias)->valores['ordem'] === ['Rita', 'Ana'], 'bancas distintas');
$copias['ofertas'][2]['unidade'] = 'ml';
recusar(fn() => $sim(Tipo::Ordenacao, $copias), DomainException::class);
conferir($sim(Tipo::Ordenacao, ['modo' => 'preco', 'ofertas' => []])->valores['analise'] === null, 'sem par');
