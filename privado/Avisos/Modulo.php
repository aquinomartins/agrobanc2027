<?php
declare(strict_types=1);

namespace Agrobanc\Avisos;

use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;

require_once __DIR__ . '/Processador.php';
require_once __DIR__ . '/ResultadosOperacao.php';

trait Modulo
{
    use ResultadosOperacao;

    private const AVISOS = ['avisosListar','avisoLer','alertasListar','alertaSalvar','alertaEstado',
        'regiaoPreferida','avisosOperacao','avisosProcessar','agendaBanca','resultadosBanca','resultadosComprador','resultadosOperacao'];

    private function preferenciasAviso(string $conta): array
    {
        $regioes = $this->sql('SELECT HEX(id) AS id,nome FROM agb_regiao WHERE ativa=1 ORDER BY nome,id LIMIT 100')->fetchAll();
        $produtos = $this->sql('SELECT HEX(p.id) AS id,p.nome,p.unidade FROM agb_produto p
            JOIN agb_produto_referencia r ON r.produto=p.id ORDER BY p.nome,p.id LIMIT 300')->fetchAll();
        $regiao = $this->sql('SELECT HEX(p.regiao) FROM agb_preferencia_regiao p
            JOIN agb_regiao r ON r.id=p.regiao AND r.ativa=1 WHERE p.conta=?',[$conta])->fetchColumn() ?: null;
        $alertas = $this->sql("SELECT HEX(a.id) AS id,HEX(a.produto) AS produto,HEX(a.regiao) AS regiao,a.tipo,a.teto,a.estado,
            p.nome,r.nome AS localidade FROM agb_alerta a JOIN agb_produto p ON p.id=a.produto
            JOIN agb_regiao r ON r.id=a.regiao WHERE a.conta=? AND a.estado<>'encerrado' ORDER BY p.nome,r.nome,a.tipo",[$conta])->fetchAll();
        return compact('regioes','produtos','regiao','alertas');
    }

    private function decidirPreferencia(string $operacao, string $titular, array $fatos): void
    {
        $recurso = 'conta:' . $titular;
        $motor = new Motor([new Politica($recurso,0,253402300799,0,0)]);
        $d = $motor->pedir(Tipo::Interacao,$titular,$recurso,$this->pessoa['geracao'],new DateTimeImmutable(),
            compact('titular','operacao') + ['autorizada'=>true] + $fatos);
        $this->exigir($d->permitida);
        $this->recurso = $recurso;
    }

    private function editarPreferencia(string $acao, string $conta, array $dados): array
    {
        if ($acao === 'alertaEstado') {
            $id = $this->idAtendimento($dados,'id');
            $estado = $dados['estado'] ?? null;
            $this->exigir(in_array($estado,['ativo','pausado','encerrado'],true),422,'campos');
            $atual = $this->sql('SELECT estado FROM agb_alerta WHERE id=UNHEX(?) AND conta=? FOR UPDATE',[$id,$conta])->fetchColumn();
            $this->exigir((bool)$atual,404,'ausente');
            $this->exigir($atual !== 'encerrado' || $estado === 'encerrado',409,'alterado');
            $this->decidirPreferencia($acao,$conta,compact('id','estado'));
            if ($atual !== $estado) {
                $this->sql('UPDATE agb_alerta SET estado=?,verificada=NULL WHERE id=UNHEX(?) AND conta=?',[$estado,$id,$conta]);
            }
            return $this->preferenciasAviso($conta);
        }
        $regiao = $this->idAtendimento($dados,'regiao');
        $this->exigir((bool)$this->sql('SELECT 1 FROM agb_regiao WHERE id=UNHEX(?) AND ativa=1 FOR SHARE',[$regiao])->fetchColumn(),422,'campos');
        if ($acao === 'regiaoPreferida') {
            $this->decidirPreferencia($acao,$conta,compact('regiao'));
            $this->sql('INSERT INTO agb_preferencia_regiao (conta,regiao) VALUES (?,UNHEX(?))
                ON DUPLICATE KEY UPDATE regiao=UNHEX(?)',[$conta,$regiao,$regiao]);
            return $this->preferenciasAviso($conta);
        }
        $produto = $this->idAtendimento($dados,'produto');
        $tipo = $dados['tipo'] ?? '';
        $this->exigir(in_array($tipo,['preco','disponibilidade'],true)
            && (bool)$this->sql('SELECT 1 FROM agb_produto_referencia WHERE produto=UNHEX(?) FOR SHARE',[$produto])->fetchColumn(),422,'campos');
        $teto = $tipo === 'preco' ? $this->inteiroCatalogo($dados,'teto',1,100000000) : null;
        $anterior = $this->sql('SELECT HEX(id) AS id,estado,teto FROM agb_alerta
            WHERE conta=? AND produto=UNHEX(?) AND regiao=UNHEX(?) AND tipo=? FOR UPDATE',[$conta,$produto,$regiao,$tipo])->fetch();
        if (!$anterior) {
            $this->exigir($this->sql('SELECT COUNT(*) FROM agb_alerta WHERE conta=?',[$conta])->fetchColumn() < 24,422,'alertasCheios');
        }
        if (!$anterior || $anterior['estado'] === 'encerrado') {
            $this->exigir($this->sql("SELECT COUNT(*) FROM agb_alerta WHERE conta=? AND estado<>'encerrado'",[$conta])->fetchColumn() < 8,422,'alertasCheios');
        }
        $this->decidirPreferencia($acao,$conta,compact('produto','regiao','tipo','teto'));
        if (!$anterior) {
            $this->sql('INSERT INTO agb_alerta (id,conta,produto,regiao,tipo,teto) VALUES (UNHEX(?),?,UNHEX(?),UNHEX(?),?,?)',
                [bin2hex(random_bytes(16)),$conta,$produto,$regiao,$tipo,$teto]);
        } elseif ($anterior['estado'] !== 'ativo' || $anterior['teto'] !== $teto) {
            $this->sql("UPDATE agb_alerta SET estado='ativo',teto=?,verificada=NULL WHERE id=UNHEX(?)",[$teto,$anterior['id']]);
        }
        return $this->preferenciasAviso($conta);
    }

    private function caixaAvisos(string $acao, string $escopo, string $destino, array $dados): array
    {
        $vigente = "(v.expira IS NULL OR (v.expira>UTC_TIMESTAMP(6) AND EXISTS (
            SELECT 1 FROM agb_alerta a WHERE a.id=v.alerta AND a.estado='ativo')))";
        if ($acao === 'avisoLer') {
            $id = $dados['id'] ?? '';
            $this->exigir(is_string($id) && preg_match('/^[A-Fa-f0-9]{64}$/D',$id),422,'campos');
            $this->exigir((bool)$this->sql("SELECT 1 FROM agb_aviso v WHERE v.id=UNHEX(?) AND v.escopo=? AND v.destino=? AND $vigente FOR SHARE",
                [$id,$escopo,$destino])->fetchColumn(),404,'ausente');
            $this->sql('UPDATE agb_aviso SET lido=COALESCE(lido,UTC_TIMESTAMP(6)) WHERE id=UNHEX(?)',[$id]);
            return ['lido'=>true];
        }
        $antes = $dados['antes'] ?? PHP_INT_MAX;
        $this->exigir(is_int($antes) && $antes > 0,422,'campos');
        $linhas = $this->sql("SELECT HEX(v.id) AS id, v.numero,v.tipo,HEX(v.recurso) AS recurso,HEX(v.banca_oferta) AS banca,
            v.criado,v.lido,p.nome FROM agb_aviso v
            LEFT JOIN agb_alerta a ON a.id=v.alerta LEFT JOIN agb_produto p ON p.id=a.produto
            WHERE v.escopo=? AND v.destino=? AND v.numero<? AND $vigente ORDER BY v.numero DESC LIMIT 31",
            [$escopo,$destino,$antes])->fetchAll();
        $avisos = array_slice($linhas,0,30);
        return ['avisos'=>$avisos,'antes'=>count($linhas)>30 ? end($avisos)['numero'] : null];
    }

    private function agendaDaBanca(string $banca): array
    {
        $linhas = $this->sql(self::INTENCAO . " WHERE p.banca=UNHEX(?) AND ap.fase IN ('confirmado','preparo','pronto')
            ORDER BY CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(i.termos USING utf8mb4),'$.retirada')) AS UNSIGNED),p.numero LIMIT 31",[$banca])->fetchAll();
        $canais = $this->sql(self::CANAL . " JOIN agb_mensagem m ON m.conversa=c.id AND m.numero=c.ultima
            WHERE o.banca_id=UNHEX(?) AND m.lado='comprador' ORDER BY m.enviada,c.numero LIMIT 31",[$banca])->fetchAll();
        return [
            'retiradas'=>array_map(self::mostrarIntencao(...),array_slice($linhas,0,30)),
            'conversas'=>array_map(self::projetarCanal(...),array_slice($canais,0,30)),
            'maisRetiradas'=>count($linhas)>30,'maisConversas'=>count($canais)>30,
        ];
    }

    private function estadoOperacional(): array
    {
        $rotina = $this->sql('SELECT ultima,duracao_ms,tratados,falhas,alertas FROM agb_rotina_aviso WHERE id=1')->fetch();
        $fila = $this->sql('SELECT COUNT(*) AS total,MIN(criado) AS maisAntigo,
            SUM(criado<UTC_TIMESTAMP()-INTERVAL 30 MINUTE) AS atrasados,
            SUM(tentativas>0) AS emReenvio FROM agb_evento_pedido WHERE processado IS NULL')->fetch();
        $lotes = $this->sql('SELECT COUNT(*) FROM agb_ocorrencia_estoque WHERE ativa=1')->fetchColumn();
        $parados = $this->sql("SELECT COUNT(*) FROM agb_pedido p JOIN agb_andamento_pedido a ON a.pedido=p.id
            JOIN agb_intencao i ON i.id=p.intencao WHERE a.fase IN ('confirmado','preparo','pronto')
            AND CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(i.termos USING utf8mb4),'$.ate')) AS UNSIGNED)<UNIX_TIMESTAMP() AND CAST(JSON_UNQUOTE(JSON_EXTRACT(CONVERT(i.termos USING utf8mb4),'$.ate')) AS UNSIGNED)>0")->fetchColumn();
        return compact('rotina','fila','lotes','parados');
    }

    private function operarAvisos(string $acao, array $dados): array
    {
        $conta = $this->pessoa['id'];
        if ($acao === 'resultadosOperacao') {
            $op = $this->operador();
            $this->permitir($acao,$op['papel'] ?? '','administracao','',$this->elevado($op));
            return $this->resultadosOperacao($dados);
        }
        if (in_array($acao,['avisosOperacao','avisosProcessar'],true)) {
            $op = $this->operador();
            $this->permitir('operarAvisos',$op['papel'] ?? '','administracao','',$this->elevado($op));
            return $acao === 'avisosProcessar' ? (new Processador($this->db))->processar() : $this->estadoOperacional();
        }
        $banca = isset($dados['banca']) ? $this->idAtendimento($dados,'banca') : null;
        if ($banca) {
            $this->autorizarBanca($banca);
        }
        return match ($acao) {
            'avisosListar','avisoLer' => $this->caixaAvisos($acao,$banca ? 'banca' : 'conta',$banca ?? $conta,$dados),
            'agendaBanca' => $this->agendaDaBanca($banca ?? throw new \Agrobanc\Http\Falha(422,'campos','')),
            'resultadosBanca' => $this->resultadosBanca($banca ?? throw new \Agrobanc\Http\Falha(422,'campos',''),$dados),
            'resultadosComprador' => $this->resultadosComprador($conta,$dados),
            'alertasListar' => $this->preferenciasAviso($conta),
            default => $this->editarPreferencia($acao,$conta,$dados),
        };
    }
}
