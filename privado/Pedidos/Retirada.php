<?php
declare(strict_types=1);

namespace Agrobanc\Pedidos;

use Agrobanc\Nucleo\{Conciliacao, Motor, Politica, Tipo};
use DateTimeImmutable;

trait Retirada
{
    private function enfileirarPedido(string $pedido, string $tipo): void
    {
        $this->sql('INSERT INTO agb_evento_pedido (id,pedido,tipo) VALUES (UNHEX(?),UNHEX(?),?)',
            [bin2hex(random_bytes(16)), $pedido, $tipo]);
    }

    private function historicoPedido(string $pedido, bool $travar = false): array
    {
        return $this->sql('SELECT versao,operacao,lado,instante FROM agb_transicao_pedido
            WHERE pedido=UNHEX(?) ORDER BY versao' . ($travar ? ' FOR SHARE' : ''), [$pedido])->fetchAll();
    }

    private function projetarRetirada(array $linha, string $lado, bool $travar = false): array
    {
        $resultado = self::mostrarIntencao($linha);
        if (!$linha['pedido']) {
            return $resultado;
        }
        $historico = $this->historicoPedido($linha['pedido'],$travar);
        $recebido = in_array('receber',array_column($historico,'operacao'),true);
        return $resultado + [
            'historico'=>$historico,
            'recebido'=>$recebido,
            'acoes'=>Conciliacao::acoes($lado,$linha['fase'],$linha['pagamento'],$recebido),
            'casos'=>$this->casosDoPedido($linha['pedido']),
        ];
    }

    private function operarRetirada(array $dados, array $linha, string $lado): array
    {
        $pedido = $linha['pedido'];
        $this->exigir(is_string($pedido),409,'pedidoSemAceite');
        $this->recurso = "pedido:$pedido";
        $operacao = $dados['operacao'] ?? '';
        $versaoEsperada = $dados['versao'] ?? null;
        $chave = $this->idAtendimento($dados,'chave');
        $this->exigir(is_int($versaoEsperada) && $versaoEsperada >= 1
            && in_array($operacao,['preparar','pronto','saida','pagamento','receber','cancelar'],true),422,'campos');
        $this->exigir($operacao === 'cancelar' || $lado === ($operacao === 'receber' ? 'comprador' : 'banca'));
        $atual = $this->sql('SELECT fase,pagamento,versao FROM agb_andamento_pedido WHERE pedido=UNHEX(?) FOR UPDATE', [$pedido])->fetch();
        $this->exigir((bool)$atual,409,'pedidoSemAceite');
        $linha = $atual + $linha;
        $ator = $this->pessoa['id'];
        $reenvio = $this->sql('SELECT operacao,lado FROM agb_transicao_pedido
            WHERE pedido=UNHEX(?) AND ator=? AND chave=UNHEX(?) FOR SHARE', [$pedido,$ator,$chave])->fetch();
        if ($reenvio) {
            $this->exigir($reenvio['operacao'] === $operacao && $reenvio['lado'] === $lado,409,'chaveUsada');
            return $this->projetarRetirada($linha,$lado,true);
        }
        $historico = $this->historicoPedido($pedido,true);
        $operacoes = array_column($historico,'operacao');
        if (in_array($operacao,$operacoes,true)) {
            return $this->projetarRetirada($linha,$lado,true);
        }
        $this->exigir($atual['versao'] === $versaoEsperada,409,'pedidoAlterado');
        $recebido = in_array('receber',$operacoes,true);
        $fatos = compact('ator','lado','pedido','operacao','chave','recebido') + $atual;
        $efeito = $this->gravarTransicaoPedido($fatos);
        return $this->projetarRetirada($efeito + $linha,$lado,true);
    }

    private function gravarTransicaoPedido(array $fatos): array
    {
        ['pedido'=>$pedido,'ator'=>$ator,'lado'=>$lado,'operacao'=>$operacao,'chave'=>$chave,'versao'=>$versao] = $fatos;
        if (Conciliacao::alteraEstoque($operacao,$fatos['fase'])) {
            $compromisso = $this->sql('SELECT HEX(c.lote) AS lote,c.estado AS compromisso,c.pacotes FROM agb_compromisso c
                WHERE c.pedido=UNHEX(?) FOR UPDATE',[$pedido])->fetch();
            $this->exigir((bool)$compromisso,409,'estoqueInconsistente');
            $estoque = $this->sql('SELECT saldo,comprometido FROM agb_estoque WHERE lote=UNHEX(?) FOR UPDATE',[$compromisso['lote']])->fetch();
            $this->exigir((bool)$estoque,409,'estoqueInconsistente');
            $fatos += $compromisso + $estoque + ['bloqueado'=>$this->loteComOcorrencia($compromisso['lote'])];
        }
        $recurso = "pedido:$pedido";
        $motor = new Motor([new Politica($recurso,0,253402300799,0,0)]);
        $decisao = $motor->pedir(Tipo::Conciliacao,$ator,$recurso,$versao,new DateTimeImmutable(),$fatos);
        $this->exigir($decisao->permitida,409,match ($decisao->motivo) {
            'estoque_inconsistente' => 'estoqueInconsistente',
            'lote_bloqueado' => 'loteBloqueado',
            default => 'transicaoIndisponivel',
        });
        $efeito = $decisao->valores;
        $movimento = null;
        if ($efeito['efeitoEstoque'] !== null) {
            $movimento = $this->efetivarCompromisso($pedido,$ator,$fatos,$efeito['efeitoEstoque']);
        }
        $this->sql('UPDATE agb_andamento_pedido SET fase=?,pagamento=?,versao=? WHERE pedido=UNHEX(?)',
            [$efeito['fase'],$efeito['pagamento'],$efeito['versao'],$pedido]);
        $this->sql('INSERT INTO agb_transicao_pedido (pedido,versao,operacao,chave,ator,lado,decisao,memoria,movimento)
            VALUES (UNHEX(?),?,?,UNHEX(?),?,?,UNHEX(?),?,UNHEX(?))',
            [$pedido,$efeito['versao'],$operacao,$chave,$ator,$lado,$decisao->id,$motor->memoria($decisao,$fatos),$movimento]);
        $this->enfileirarPedido($pedido,'pedido_' . $operacao);
        if ($efeito['fase'] === 'concluido' && $fatos['fase'] !== 'concluido') {
            $this->enfileirarPedido($pedido,'pedido_cumprido');
        }
        return $efeito;
    }

    private function efetivarCompromisso(string $pedido, string $ator, array $fatos, string $efeito): ?string
    {
        $pacotes = $fatos['pacotes'];
        $lote = $fatos['lote'];
        $saida = $efeito === 'baixado';
        $this->exigir($this->sql('UPDATE agb_compromisso SET estado=? WHERE pedido=UNHEX(?) AND estado=?',
            [$efeito,$pedido,'ativo'])->rowCount() === 1,409,'estoqueInconsistente');
        $this->exigir($this->sql('UPDATE agb_estoque SET saldo=saldo-?, comprometido=comprometido-?
            WHERE lote=UNHEX(?) AND comprometido>=?', [$saida ? $pacotes : 0,$pacotes,$lote,$pacotes])->rowCount() === 1,
            409,'estoqueInconsistente');
        if (!$saida) {
            return null;
        }
        $id = strtoupper(bin2hex(random_bytes(16)));
        $this->sql("INSERT INTO agb_movimento (id,lote,autor,tipo,quantidade,motivo)
            VALUES (UNHEX(?),UNHEX(?),?,'saida_pedido',?,?)",[$id,$lote,$ator,$pacotes,"Retirada do pedido $pedido"]);
        return $id;
    }
}
