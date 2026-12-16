<?php
declare(strict_types=1);

use Agrobanc\Nucleo\{Motor, Politica, Tipo};

$instante = new DateTimeImmutable('@1797500000');
$corte = $instante->getTimestamp();
$politica = new Motor([new Politica('cumprimento',0,253402300799,0,0)]);
$compradores = array_map(static fn(int $id) => "pessoa-$id",range(1,10));
$completo = ['saida'=>$corte-10,'pagamento'=>$corte-9,'recebido'=>$corte-8,'origem'=>'comparacao'];
$pedidos = [
    ['id'=>'pedido-1','comprador'=>'pessoa-1'] + $completo,
    ['id'=>'pedido-2','comprador'=>'pessoa-1'] + $completo,
    ['id'=>'pedido-3','comprador'=>'pessoa-2'] + $completo,
    ['id'=>'pedido-4','comprador'=>'pessoa-3','estorno'=>$corte-7] + $completo,
    ['id'=>'pedido-5','comprador'=>'pessoa-4','cancelado'=>$corte-7],
    ['id'=>'pedido-6','comprador'=>'pessoa-5','pagamento'=>$corte-2],
    ['id'=>'pedido-7','comprador'=>'pessoa-6','recebido'=>$corte+1] + $completo,
    ['id'=>'pedido-8','comprador'=>'pessoa-7','recebido'=>$corte-1],
];
$fatos = compact('pedidos','compradores','corte') + ['modo'=>'cumprimento','responsavel'=>'auditor'];
$calcular = static fn($dados) => $politica->pedir(Tipo::Resultado,'auditor','cumprimento',1,$instante,$dados);
$d = $calcular($fatos);
conferir($d->valores['participacao'] === [2,10] && $d->valores['cumpridos'] === 3
    && $d->valores['estornados'] === 1 && $d->valores['cancelados'] === 1 && $d->valores['pendentes'] === 3,
    'T18 compradores únicos, inclusive quem não clicou na base');
conferir($calcular(['compradores'=>[]]+$fatos)->valores['participacao'] === null,'base vazia sem taxa');
unset($fatos['compradores']);
conferir($calcular($fatos)->valores['elegiveis'] === null && $calcular($fatos)->valores['atendidos'] === 2,'base ausente conserva contagem observada');
echo "OK · E07.3 D11 · T18 2/10, pagamento e recebimento independentes, estorno, cancelamento e base ausente.\n";
