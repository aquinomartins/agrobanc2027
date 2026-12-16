<?php
declare(strict_types=1);

namespace Agrobanc\Suporte;

trait Ocorrencias
{
    private function loteComOcorrencia(string $lote): bool
    {
        return (bool)$this->sql('SELECT 1 FROM agb_ocorrencia_estoque WHERE lote=UNHEX(?) AND ativa=1 FOR SHARE',[$lote])->fetchColumn();
    }

    private function registrarFalta(string $lote, array $estoque, int $contado, string $chave): array
    {
        $this->exigir(!$this->loteComOcorrencia($lote),409,'loteBloqueado');
        $ocorrencia = strtoupper(bin2hex(random_bytes(16)));
        $this->sql('INSERT INTO agb_ocorrencia_estoque (id,lote,autor,chave,contado,saldo,comprometido)
            VALUES (UNHEX(?),UNHEX(?),?,UNHEX(?),?,?,?)',[$ocorrencia,$lote,$this->pessoa['id'],$chave,
            $contado,$estoque['saldo'],$estoque['comprometido']]);
        $casos = [];
        // O lote já está bloqueado. Todo aceite e baixa do mesmo lote precisa desse bloqueio.
        $afetados = $this->sql("SELECT HEX(pedido) FROM agb_compromisso WHERE lote=UNHEX(?) AND estado='ativo' ORDER BY pedido FOR SHARE",
            [$lote])->fetchAll(\PDO::FETCH_COLUMN);
        foreach ($afetados as $pedido) {
            $chaveCaso = substr(hash('sha256',$ocorrencia . $pedido),0,32);
            $casos[] = $this->abrirCaso($pedido,'falta','banca',$chaveCaso,
                'A contagem física ficou abaixo dos compromissos do lote. A banca está conferindo o pedido.',$ocorrencia);
        }
        $this->recurso = "lote:$lote";
        return compact('ocorrencia','contado','casos') + ['bloqueado'=>true];
    }

    private function conferirLote(string $banca, array $dados): array
    {
        $lote = $this->idCatalogo($dados,'lote');
        $chave = $this->idCatalogo($dados,'chaveEnvio');
        $declarado = $this->inteiroCatalogo($dados,'saldoAtual',0,1000000);
        $contado = $this->inteiroCatalogo($dados,'contado',0,1000000);
        $estoque = $this->loteOferta($banca,$lote);
        $this->exigir($estoque['saldo'] === $declarado && $contado <= $declarado,409,'contagemDivergente');
        $this->recurso = "lote:$lote";
        if ($contado < $estoque['comprometido']) {
            return $this->registrarFalta($lote,$estoque,$contado,$chave);
        }
        if ($contado < $declarado) {
            $this->movimentarOferta($lote,'perda',$declarado-$contado,'Perda apurada em contagem física',$declarado,$estoque['comprometido']);
        }
        $this->sql('UPDATE agb_ocorrencia_estoque SET conferida=UTC_TIMESTAMP(6) WHERE lote=UNHEX(?) AND ativa=1',[$lote]);
        return ['bloqueado'=>false,'saldo'=>$contado];
    }
}
