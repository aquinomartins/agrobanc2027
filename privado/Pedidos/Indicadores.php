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

    private function periodoPedidos(array $dados): array
    {
        $inicio = $this->dataIndicador($dados,'inicio');
        $fim = $this->dataIndicador($dados,'fim')->modify('+1 day');
        $agora = new DateTimeImmutable();
        $this->exigir($inicio < $fim && $inicio <= $agora && $inicio->modify('+31 days') >= $fim,422,'campos');
        return [$inicio->getTimestamp(),$fim->getTimestamp(),$agora];
    }

    private function evidenciasPedido(int $inicio, int $fim, string $escopo = '', ?string $destino = null): array
    {
        $filtro = match ($escopo) {
            'banca' => ' AND p.banca=UNHEX(?)',
            'comprador' => ' AND p.comprador=?',
            default => '',
        };
        $operacao = $escopo === 'operacao';
        $campos = $operacao ? ',HEX(p.banca) AS banca,HEX(bp.regiao) AS regiao,
            HEX(COALESCE(cb.categoria,prf.categoria)) AS categoria' : '';
        $classificacao = $operacao ? 'LEFT JOIN agb_banca_perfil bp ON bp.banca=p.banca
            LEFT JOIN agb_classificacao_banca cb ON cb.banca=p.banca AND cb.produto=l.produto_id
            LEFT JOIN agb_produto_referencia prf ON prf.produto=l.produto_id' : '';
        $grupos = $operacao ? ',bp.regiao,cb.categoria,prf.categoria' : '';
        $parametros = $destino === null ? [$inicio,$fim] : [$inicio,$fim,$destino];
        $pedidos = $this->sql("SELECT HEX(p.id) AS id,p.comprador,p.origem,HEX(l.produto_id) AS produto,pr.nome $campos,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='saida' THEN t.instante END)) AS saida,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='pagamento' THEN t.instante END)) AS pagamento,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='receber' THEN t.instante END)) AS recebido,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='cancelar' THEN t.instante END)) AS cancelado,
            TIMESTAMPDIFF(SECOND,'1970-01-01', MAX(CASE WHEN t.operacao='estorno_integral' THEN t.instante END)) AS estorno
            FROM agb_pedido p LEFT JOIN agb_transicao_pedido t ON t.pedido=p.id
            LEFT JOIN agb_compromisso c ON c.pedido=p.id LEFT JOIN agb_lote l ON l.id=c.lote
            LEFT JOIN agb_produto pr ON pr.id=l.produto_id
            $classificacao
            WHERE p.criado>=FROM_UNIXTIME(?) AND p.criado<FROM_UNIXTIME(?) $filtro
            GROUP BY p.id,p.comprador,p.origem,l.produto_id,pr.nome $grupos ORDER BY p.id LIMIT 2001",$parametros)->fetchAll();
        $this->exigir(count($pedidos)<=2000,422,'janelaAmpla');
        return $pedidos;
    }

    private function calcularCumprimento(array $pedidos, DateTimeImmutable $agora, int $vendasExternas = 0): array
    {
        $responsavel = $this->pessoa['id'];
        $corte = $agora->getTimestamp();
        $motor = new Motor([new Politica('cumprimento',0,253402300799,0,0)]);
        $d = $motor->pedir(Tipo::Resultado,$responsavel,'cumprimento',1,$agora,
            compact('responsavel','pedidos','corte','vendasExternas') + ['modo'=>'cumprimento']);
        $this->exigir($d->permitida);
        return ['id'=>$d->id,'politica'=>$d->contexto->politica,'corte'=>$corte,'resultado'=>$d->valores];
    }

    private function indicadoresPedido(array $dados): array
    {
        $op = $this->operador();
        $this->permitir('pedidoIndicadores',$op['papel'] ?? '', 'administracao','',$this->elevado($op));
        [$inicio,$fim,$agora] = $this->periodoPedidos($dados);
        $pedidos = $this->evidenciasPedido($inicio,$fim);
        $vendasExternas = $this->sql("SELECT COUNT(*) FROM agb_movimento WHERE tipo='venda_externa'
            AND instante>=FROM_UNIXTIME(?) AND instante<FROM_UNIXTIME(?)",[$inicio,$fim])->fetchColumn();
        return $this->calcularCumprimento($pedidos,$agora,$vendasExternas);
    }

    private function resultadosComprador(string $conta, array $dados): array
    {
        [$inicio,$fim,$agora] = $this->periodoPedidos($dados);
        $r = $this->calcularCumprimento($this->evidenciasPedido($inicio,$fim,'comprador',$conta),$agora);
        return ['resultado'=>array_intersect_key($r['resultado'],array_flip(['confirmados','cumpridos','pendentes','cancelados','estornados']))];
    }

    private function resultadosBanca(string $banca, array $dados): array
    {
        [$inicio,$fim,$agora] = $this->periodoPedidos($dados);
        $exposicao = $this->sql("SELECT HEX(p.id) AS produto,p.nome,
                SUM(e.evento='visivel' AND e.posicao=1) AS primeira,SUM(e.evento='visivel' AND e.posicao=2) AS segunda,
                SUM(e.evento='abrir') AS aberturas
            FROM agb_exposicao e JOIN agb_comparacao c ON c.id=e.comparacao
            JOIN agb_oferta o ON o.banca_id=UNHEX(?) AND o.id=UNHEX(JSON_UNQUOTE(JSON_EXTRACT(
                CONVERT(c.memoria USING utf8mb4),IF(e.posicao=1,'$.decisao.valores.ordem[0]','$.decisao.valores.ordem[1]'))))
            JOIN agb_lote l ON l.id=o.lote_id JOIN agb_produto p ON p.id=l.produto_id
            WHERE e.ocorrida>=FROM_UNIXTIME(?) AND e.ocorrida<FROM_UNIXTIME(?)
            GROUP BY p.id,p.nome ORDER BY p.nome,p.id LIMIT 301",[$banca,$inicio,$fim])->fetchAll();
        $perdas = $this->sql("SELECT HEX(p.id) AS produto,p.nome,SUM(m.quantidade) AS perdas
            FROM agb_movimento m JOIN agb_lote l ON l.id=m.lote JOIN agb_produto p ON p.id=l.produto_id
            WHERE l.banca_id=UNHEX(?) AND m.tipo='perda' AND m.instante>=FROM_UNIXTIME(?) AND m.instante<FROM_UNIXTIME(?)
            GROUP BY p.id,p.nome LIMIT 301",[$banca,$inicio,$fim])->fetchAll();
        $this->exigir(count($exposicao)<=300 && count($perdas)<=300,422,'janelaAmpla');
        $grupos = [];
        foreach ($this->evidenciasPedido($inicio,$fim,'banca',$banca) as $pedido) {
            $grupos[$pedido['produto'] ?? ''][] = $pedido;
        }
        $produtos = array_column([...$exposicao,...$perdas], 'nome','produto');
        foreach ($grupos as $produto => $pedidos) {
            $produtos[$produto] = $pedidos[0]['nome'] ?? 'Produto sem vínculo';
        }
        asort($produtos,SORT_NATURAL | SORT_FLAG_CASE);
        $exposicao = array_column($exposicao,null,'produto');
        $perdas = array_column($perdas,'perdas','produto');
        $itens = [];
        foreach ($produtos as $produto => $nome) {
            $resumo = $this->calcularCumprimento($grupos[$produto] ?? [],$agora)['resultado'];
            $itens[] = compact('produto','nome') + [
                'perdas'=>(int)($perdas[$produto] ?? 0),
                'primeira'=>(int)($exposicao[$produto]['primeira'] ?? 0),'segunda'=>(int)($exposicao[$produto]['segunda'] ?? 0),
                'aberturas'=>(int)($exposicao[$produto]['aberturas'] ?? 0),
            ] + array_intersect_key($resumo,array_flip(['confirmados','cumpridos','pendentes','cancelados','estornados']));
        }
        return ['produtos'=>$itens];
    }
}
