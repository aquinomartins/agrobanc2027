<?php
declare(strict_types=1);

namespace Agrobanc\Pedidos;

use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;
use DateTimeZone;

trait Indicadores
{
    private function auditarRetirada(string $pedido): array
    {
        $linhas = $this->sql('SELECT versao,operacao,ator,lado,instante,LOWER(HEX(decisao)) AS id,memoria,HEX(movimento) AS movimento
            FROM agb_transicao_pedido WHERE pedido=UNHEX(?) ORDER BY versao',[$pedido])->fetchAll();
        return array_map(static function (array $evento): array {
            $evento['decisao'] = Motor::reproduzir($evento['memoria'],$evento['id']);
            unset($evento['id'],$evento['memoria']);
            return $evento;
        },$linhas);
    }

    private function dataIndicador(array $dados, string $nome): DateTimeImmutable
    {
        $valor = $dados[$nome] ?? '';
        $this->exigir(is_string($valor) && preg_match('/^\d{4}-\d{2}-\d{2}$/D',$valor) === 1,422,'campos');
        $data = DateTimeImmutable::createFromFormat('!Y-m-d',$valor,new DateTimeZone('America/Sao_Paulo'));
        $this->exigir($data && $data->format('Y-m-d') === $valor,422,'campos');
        return $data;
    }

    private function indicadoresPedido(array $dados): array
    {
        $op = $this->operador();
        $this->permitir('pedidoIndicadores',$op['papel'] ?? '', 'administracao','',$this->elevado($op));
        $inicio = $this->dataIndicador($dados,'inicio');
        $fim = $this->dataIndicador($dados,'fim')->modify('+1 day');
        $agora = new DateTimeImmutable();
        $this->exigir($inicio < $fim && $inicio <= $agora && $inicio->modify('+31 days') >= $fim,422,'campos');
        $teto = 2000;
        $pedidos = $this->sql("SELECT HEX(p.id) AS id,p.comprador, p.origem,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='saida' THEN t.instante END)) AS saida,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='pagamento' THEN t.instante END)) AS pagamento,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='receber' THEN t.instante END)) AS recebido,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='cancelar' THEN t.instante END)) AS cancelado,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='estorno_integral' THEN t.instante END)) AS estorno
            FROM agb_pedido p LEFT JOIN agb_transicao_pedido t ON t.pedido=p.id
            WHERE p.criado>=FROM_UNIXTIME(?) AND p.criado<FROM_UNIXTIME(?)
            GROUP BY p.id,p.comprador,p.origem ORDER BY p.id LIMIT 2001", [$inicio->getTimestamp(),$fim->getTimestamp()])->fetchAll();
        $this->exigir(count($pedidos) <= $teto,422,'janelaAmpla');
        $vendasExternas = $this->sql("SELECT COUNT(*) FROM agb_movimento WHERE tipo='venda_externa'
            AND instante>=FROM_UNIXTIME(?) AND instante<FROM_UNIXTIME(?)",[$inicio->getTimestamp(),$fim->getTimestamp()])->fetchColumn();
        $responsavel = $this->pessoa['id'];
        $corte = $agora->getTimestamp();
        $motor = new Motor([new Politica('cumprimento',0,253402300799,0,0)]);
        $d = $motor->pedir(Tipo::Resultado,$responsavel,'cumprimento',1,$agora,
            compact('responsavel','pedidos','corte','vendasExternas') + ['modo'=>'cumprimento']);
        $this->exigir($d->permitida);
        return ['id'=>$d->id,'politica'=>$d->contexto->politica,'corte'=>$corte,'resultado'=>$d->valores];
    }
}
