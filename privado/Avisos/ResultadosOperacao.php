<?php
declare(strict_types=1);

namespace Agrobanc\Avisos;

use Agrobanc\Feira\Catalogo;

trait ResultadosOperacao
{
    private function custosOperacao(array $dados, int $cumpridos): ?array
    {
        if (!isset($dados['custos'])) {
            return null;
        }
        $this->exigir(is_array($dados['custos']),422,'campos');
        $centavos = [];
        foreach (['hospedagem','arquivos','avisos','suporte','teto'] as $campo) {
            $centavos[$campo] = $this->inteiroCatalogo($dados['custos'],$campo,0,1000000000);
        }
        $teto = $centavos['teto'];
        unset($centavos['teto']);
        $total = array_sum($centavos);
        return ['total'=>$total,'teto'=>$teto,'acimaDoTeto'=>$total>$teto,
            'porCompra'=>$cumpridos ? intdiv($total+intdiv($cumpridos,2),$cumpridos) : null];
    }

    private function resultadosOperacao(array $dados): array
    {
        [$inicio,$fim,$corte] = $this->periodoPedidos($dados);
        $pedidos = $this->evidenciasPedido($inicio,$fim,'operacao');
        $bancasElegiveis = (new Catalogo($this->db))->bancasDisponiveis();
        $this->exigir(count($bancasElegiveis)<=2000,422,'janelaAmpla');
        $elegiveis = array_fill_keys($bancasElegiveis,true);
        $pedidosBanca = $pedidosGrupo = [];
        foreach ($pedidos as $pedido) {
            $pedidosGrupo[($pedido['regiao'] ?? '') . ':' . ($pedido['categoria'] ?? '')][] = $pedido;
            if (isset($elegiveis[$pedido['banca']])) {
                $pedidosBanca[$pedido['banca']][] = $pedido;
            }
        }
        $bancasComVenda = 0;
        foreach ($pedidosBanca as $vendas) {
            $bancasComVenda += (int)($this->calcularCumprimento($vendas,$corte)['resultado']['cumpridos'] > 0);
        }
        $resultado = $this->calcularCumprimento($pedidos,$corte)['resultado'];
        $custos = $this->custosOperacao($dados,$resultado['cumpridos']);
        $recortes = $this->atividadePorRecorte($inicio,$fim,$pedidosGrupo,$corte);
        $diaInicio = $this->dataIndicador($dados,'inicio')->format('Y-m-d');
        $diaFim = $this->dataIndicador($dados,'fim')->format('Y-m-d');
        $abastecimento = $this->sql('SELECT r.nome AS regiao,p.nome AS produto,p.unidade,
            SUM(a.zero) AS zero,SUM(a.uma) AS uma,SUM(a.varias) AS varias,SUM(a.sem_estoque) AS semEstoque
            FROM agb_busca_abastecimento a JOIN agb_regiao r ON r.id=a.regiao JOIN agb_produto p ON p.id=a.produto
            WHERE a.dia BETWEEN ? AND ? GROUP BY r.id,r.nome,p.id,p.nome,p.unidade
            ORDER BY SUM(a.zero) DESC,r.nome,p.nome,p.unidade LIMIT 51',[$diaInicio,$diaFim])->fetchAll();
        return [
            'resultado'=>array_intersect_key($resultado,array_flip(['confirmados','cumpridos','cancelados','pendentes','estornados'])),
            'participacao'=>['elegiveis'=>count($elegiveis),'comVenda'=>$bancasComVenda],
            'custos'=>$custos,'recortes'=>$recortes,
            'abastecimento'=>array_slice($abastecimento,0,50),'maisAbastecimento'=>count($abastecimento)>50,
        ];
    }

    private function atividadePorRecorte(int $inicio, int $fim, array $pedidosGrupo, \DateTimeImmutable $corte): array
    {
        $dimensoes = 'LEFT JOIN agb_banca_perfil bp ON bp.banca=l.banca_id
            LEFT JOIN agb_classificacao_banca cb ON cb.banca=l.banca_id AND cb.produto=l.produto_id
            LEFT JOIN agb_produto_referencia rf ON rf.produto=l.produto_id';
        $linhas = $this->sql("WITH atividade AS (
            SELECT bp.regiao,COALESCE(cb.categoria,rf.categoria) AS categoria,
                SUM(e.posicao=1) AS primeira,SUM(e.posicao=2) AS segunda,0 AS perdas
            FROM agb_exposicao e JOIN agb_comparacao cm ON cm.id=e.comparacao
            JOIN agb_oferta o ON o.id=UNHEX(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(cm.memoria USING utf8mb4),
                IF(e.posicao=1,'$.decisao.valores.ordem[0]','$.decisao.valores.ordem[1]'))))
            JOIN agb_lote l ON l.id=o.lote_id $dimensoes
            WHERE e.evento='visivel' AND e.ocorrida>=FROM_UNIXTIME(?) AND e.ocorrida<FROM_UNIXTIME(?)
            GROUP BY bp.regiao,COALESCE(cb.categoria,rf.categoria)
            UNION ALL
            SELECT bp.regiao,COALESCE(cb.categoria,rf.categoria),0,0,SUM(m.quantidade)
            FROM agb_movimento m JOIN agb_lote l ON l.id=m.lote $dimensoes
            WHERE m.tipo='perda' AND m.instante>=FROM_UNIXTIME(?) AND m.instante<FROM_UNIXTIME(?)
            GROUP BY bp.regiao,COALESCE(cb.categoria,rf.categoria)
        ) SELECT HEX(regiao) AS regiao,HEX(categoria) AS categoria,
            SUM(primeira) AS primeira,SUM(segunda) AS segunda,SUM(perdas) AS perdas
        FROM atividade GROUP BY regiao,categoria LIMIT 301",[$inicio,$fim,$inicio,$fim])->fetchAll();
        $grupos = [];
        foreach ($linhas as $linha) {
            $grupos[($linha['regiao'] ?? '') . ':' . ($linha['categoria'] ?? '')] = $linha;
        }
        $chaves = array_keys($grupos + $pedidosGrupo);
        $this->exigir(count($chaves)<=300,422,'janelaAmpla');
        $nomesRegiao = array_column($this->sql('SELECT HEX(id) AS id,nome FROM agb_regiao')->fetchAll(),'nome','id');
        $nomesCategoria = array_column($this->sql('SELECT HEX(id) AS id,nome FROM agb_categoria')->fetchAll(),'nome','id');
        $resultado = [];
        foreach ($chaves as $chave) {
            [$regiao,$categoria] = explode(':',$chave);
            $totais = $this->calcularCumprimento($pedidosGrupo[$chave] ?? [],$corte)['resultado'];
            $resultado[] = [
                'regiao'=>$nomesRegiao[$regiao] ?? 'Sem região','categoria'=>$nomesCategoria[$categoria] ?? 'Sem categoria',
                'primeira'=>(int)($grupos[$chave]['primeira'] ?? 0),'segunda'=>(int)($grupos[$chave]['segunda'] ?? 0),
                'perdas'=>(int)($grupos[$chave]['perdas'] ?? 0),
                'cancelados'=>$totais['cancelados'],'estornados'=>$totais['estornados'],
            ];
        }
        usort($resultado,static fn(array $a,array $b) => [$a['regiao'],$a['categoria']] <=> [$b['regiao'],$b['categoria']]);
        return $resultado;
    }
}
