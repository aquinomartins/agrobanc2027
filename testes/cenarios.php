<?php
declare(strict_types=1);

use Agrobanc\Nucleo\{Motor, Politica, Tipo};

require_once __DIR__ . '/../privado/Nucleo/carregar.php';

function peras(string $modo): array
{
    $ofertas = [];
    foreach (['Rita' => 2300, 'João' => 2400, 'Ana' => 2500] as $nome => $preco) {
        $ofertas[] = ['id' => $nome, 'banca' => $nome, 'produto' => 'Pera Williams', 'unidade' => 'g',
            'conteudo' => 1000, 'preco' => $preco, 'demanda' => 1, 'minimo' => 1, 'saldo' => 20,
            'encargos' => 0, 'retirada' => $nome === 'Ana' ? 1797609600 : 1797696000];
    }
    return compact('modo', 'ofertas');
}

function periodo(int $quantidade, int $clientes, int $lojas): array
{
    $pedidos = [];
    for ($i = 0; $i < $quantidade; $i++) {
        $pedidos[] = ['id' => "p$i", 'comprador' => 'c' . ($i % $clientes), 'banca' => 'b' . ($i % $lojas),
            'confirmado' => 11, 'observado' => 15, 'estado' => $i < 5 ? 'cancelado' : 'cumprido'];
    }
    return ['pedidos' => $pedidos, 'ticket' => 5000, 'taxa' => 1000,
        'variavel' => 200, 'fixos' => 20000, 'outros' => 0, 'verba' => 12000];
}

function economia(): array
{
    return ['mercado' => 'ensaio', 'inicio' => 10, 'fim' => 20, 'corte' => 25,
        'compradores' => array_map(fn($i) => "c$i", range(0, 999)),
        'bancas' => array_map(fn($i) => "b$i", range(0, 9)),
        'referencia' => periodo(105, 80, 6), 'candidata' => periodo(120, 90, 7)];
}

function demonstrar(): array
{
    $ativa = new Politica('ensaio', 1, 2000000000, 500, 0);
    $data = new DateTimeImmutable('2026-12-14T10:00:00-03:00');
    $saida = ['avaliador' => Motor::VERSAO, 'unidade' => 'centavos', 'simulacao' => true];
    foreach ([500, 869, 870, 1000] as $teto) {
        $p = $ativa->clonar($teto, 0);
        foreach (['antecipar', 'preco'] as $modo) {
            $d = (new Motor([$p]))->pedir(Tipo::Ordenacao, 'teste', 'ensaio', 1, $data, peras($modo), true);
            $saida['peras'][$teto][$modo] = $d->valores + ['versao' => $p->versao()];
        }
    }
    foreach ([100, 39, 40] as $bonus) {
        $p = $ativa->clonar(500, $bonus);
        $motor = new Motor([$p]);
        $d = $motor->pedir(Tipo::Resultado, 'teste', 'ensaio', 1, $data, economia(), true);
        $saida['incentivos'][$bonus] = $d->valores + ['versao' => $p->versao()];
    }
    return $saida;
}
