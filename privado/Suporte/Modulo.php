<?php
declare(strict_types=1);

namespace Agrobanc\Suporte;

use Agrobanc\Nucleo\{Decisao, Motor, Politica, Tipo};
use DateTimeImmutable;

require_once __DIR__ . '/Ocorrencias.php';

trait Modulo
{
    use Ocorrencias;

    private const SUPORTE = ['casoAbrir','casosListar','casoConsultar','casoRegistrar'];

    private const CASO = 'SELECT HEX(c.id) AS id,c.numero,HEX(c.pedido) AS pedido,c.tipo,c.status,c.prazo,c.criada,c.responsavel,
        HEX(p.intencao) AS intencao, HEX(p.banca) AS banca
        FROM agb_caso c JOIN agb_pedido p ON p.id=c.pedido';

    private function decidirCaso(string $caso, string $operacao, string $lado, array $fatos): array
    {
        $ator = $this->pessoa['id'];
        $this->recurso = "caso:$caso";
        $motor = new Motor([new Politica($this->recurso,0,253402300799,0,0)]);
        $fatos = compact('caso','operacao','lado','ator') + ['autorizado'=>true] + $fatos;
        $decisao = $motor->pedir(Tipo::Intervencao,$ator,$this->recurso,1,new DateTimeImmutable(),$fatos);
        $this->exigir($decisao->permitida,409,'casoIndisponivel');
        return [$decisao,$motor->memoria($decisao,$fatos)];
    }

    private function notaCaso(array $dados): string
    {
        $valor = $dados['texto'] ?? null;
        $this->exigir(is_string($valor) && preg_match('/\A[\s\S]{1,600}\z/u',$valor)
            && !preg_match('/\p{Cc}/u',str_replace(["\n","\r","\t"],'',$valor)),422,'campos');
        $valor = trim(str_replace(["\r\n","\r"],"\n",$valor));
        $this->exigir($valor !== '',422,'campos');
        return $valor;
    }

    private static function resumoCaso(array $caso): array
    {
        return array_intersect_key($caso,array_flip(['id','pedido','intencao','banca','tipo','status','prazo','criada']));
    }

    private function casosDoPedido(string $pedido): array
    {
        $linhas = $this->sql(self::CASO . ' WHERE c.pedido=UNHEX(?) ORDER BY c.numero DESC LIMIT 30',[$pedido])->fetchAll();
        return array_map(self::resumoCaso(...),$linhas);
    }

    private function anotarCaso(string $caso, string $lado, string $acao, string $chave, string $texto,
        array $fatos, ?string $desfecho = null, ?int $quantidade = null): Decisao
    {
        [$decisao,$memoria] = $this->decidirCaso($caso,$acao,$lado,$fatos);
        $this->sql('INSERT INTO agb_caso_evento (caso,operador,lado,acao,chave,desfecho,texto,quantidade,decisao,memoria)
            VALUES (UNHEX(?),?,?,?,UNHEX(?),?,?,?,UNHEX(?),?)',
            [$caso,$this->pessoa['id'],$lado,$acao,$chave,$desfecho,$texto,$quantidade,$decisao->id,$memoria]);
        return $decisao;
    }

    private function abrirCaso(string $pedido, string $tipo, string $lado, string $chave, string $texto, ?string $ocorrencia = null): string
    {
        $anterior = $this->sql("SELECT HEX(c.id) AS id,HEX(c.pedido) AS pedido,c.tipo,e.texto,e.lado FROM agb_caso c
            JOIN agb_caso_evento e ON e.caso=c.id AND e.acao='abrir' WHERE c.abertura=? AND c.chave=UNHEX(?) FOR SHARE",
            [$this->pessoa['id'],$chave])->fetch();
        if ($anterior) {
            $this->exigir($anterior['pedido'] === $pedido && $anterior['tipo'] === $tipo
                && $anterior['texto'] === $texto && $anterior['lado'] === $lado,409,'chaveUsada');
            return $anterior['id'];
        }
        $aberto = $this->sql('SELECT HEX(id) FROM agb_caso WHERE pedido=UNHEX(?) AND tipo=? AND ativo=1 FOR UPDATE',
            [$pedido,$tipo])->fetchColumn();
        if ($aberto) {
            $this->exigir($ocorrencia !== null,409,'casoJaAberto');
            return $aberto;
        }
        $id = strtoupper(bin2hex(random_bytes(16)));
        $this->sql('INSERT INTO agb_caso (id,pedido,ocorrencia,tipo,abertura,chave,prazo)
            VALUES (UNHEX(?),UNHEX(?),UNHEX(?),?,?,UNHEX(?),UTC_TIMESTAMP()+INTERVAL 48 HOUR)',
            [$id,$pedido,$ocorrencia,$tipo,$this->pessoa['id'],$chave]);
        $this->anotarCaso($id,$lado,'abrir',$chave,$texto,['estado'=>'novo','pedido'=>$pedido,'tipo'=>$tipo,'ocorrencia'=>$ocorrencia]);
        $this->enfileirarPedido($pedido,'caso_' . $id);
        return $id;
    }

    private function consultarCaso(array $caso, string $lado): array
    {
        $id = $caso['id'];
        $dados = self::resumoCaso($caso);
        $dono = $caso['responsavel'] === $this->pessoa['id'];
        if ($lado === 'suporte' && !$dono) {
            return $dados + ['historico'=>[],'acoes'=>$this->casoAtribuivel($caso) ? ['assumir'] : []];
        }
        $eventos = $this->sql('SELECT lado,acao,desfecho,texto,quantidade,criado FROM agb_caso_evento
            WHERE caso=UNHEX(?) ORDER BY id DESC LIMIT 120',[$id])->fetchAll();
        $estado = $this->sql('SELECT ap.fase,ap.pagamento,HEX(c.movimento) AS movimento
            FROM agb_andamento_pedido ap LEFT JOIN agb_transicao_pedido c ON c.pedido=ap.pedido AND c.operacao=?
            WHERE ap.pedido=UNHEX(?)',['saida',$caso['pedido']])->fetch();
        $acoes = $caso['status'] === 'resolvido' ? [] : ['comentar'];
        if ($acoes && $lado === 'suporte') {
            $acoes[] = 'resolver';
        }
        if ($acoes && $lado === 'banca' && $caso['tipo'] === 'devolucao' && !empty($estado['movimento'])
            && !$this->sql('SELECT 1 FROM agb_devolucao_quarentena WHERE pedido=UNHEX(?)',[$caso['pedido']])->fetchColumn()) {
            $acoes[] = 'devolver';
        }
        return $dados + ['historico'=>array_reverse($eventos),'acoes'=>$acoes,'pedidoEstado'=>$estado];
    }

    private function casoAtribuivel(array $caso): bool
    {
        if ($caso['status'] === 'resolvido') {
            return false;
        }
        if ($caso['responsavel'] === null) {
            return true;
        }
        return !$this->sql("SELECT 1 FROM agb_operador o JOIN agb_chave k ON k.id=o.chave AND k.conta=o.conta
            JOIN agb_conta c ON c.id=o.conta WHERE o.conta=? AND o.papel='suporte' AND o.revogado IS NULL
            AND k.revogada IS NULL AND c.ativa=1 AND o.valido_ate>UTC_TIMESTAMP() FOR SHARE",[$caso['responsavel']])->fetchColumn();
    }

    private function registrarCaso(array $caso, string $lado, array $dados): void
    {
        $id = $caso['id'];
        $operacao = $dados['operacao'] ?? '';
        $this->exigir(in_array($operacao,['assumir','comentar','devolver','resolver'],true),422,'campos');
        $chave = $this->idAtendimento($dados,'chave');
        $texto = $operacao === 'assumir' ? 'Atendimento atribuído.' : $this->notaCaso($dados);
        $desfecho = $operacao === 'resolver' ? $this->campo($dados,'desfecho',24) : null;
        $estornoConferido = ($dados['estornoConferido'] ?? false) === true;
        $this->exigir($desfecho !== 'estornado' || $estornoConferido,409,'casoIndisponivel');
        $quantidade = $operacao === 'devolver' ? $this->inteiroCatalogo($dados,'quantidade',1,1000000) : null;
        $repetido = $this->sql('SELECT acao,lado,texto,desfecho,quantidade FROM agb_caso_evento
            WHERE caso=UNHEX(?) AND operador=? AND chave=UNHEX(?) FOR SHARE',[$id,$this->pessoa['id'],$chave])->fetch();
        if ($repetido) {
            $this->exigir($repetido === ['acao'=>$operacao,'lado'=>$lado,'texto'=>$texto,'desfecho'=>$desfecho,'quantidade'=>$quantidade],
                409,'chaveUsada');
            return;
        }
        $pedido = $caso['pedido'];
        $fatos = ['estado'=>$caso['status'],'atribuido'=>$caso['responsavel'] === $this->pessoa['id'],'pedido'=>$pedido,'tipo'=>$caso['tipo']];
        if ($operacao === 'assumir') {
            $fatos['atribuivel'] = $lado === 'suporte' && $this->casoAtribuivel($caso);
        } elseif ($operacao === 'devolver') {
            $compromisso = $this->sql('SELECT pacotes,estado FROM agb_compromisso WHERE pedido=UNHEX(?) FOR SHARE',[$pedido])->fetch();
            $fatos += ['saiu'=>($compromisso['estado'] ?? '') === 'baixado','pacotes'=>$compromisso['pacotes'] ?? 0,'quantidade'=>$quantidade];
        } elseif ($operacao === 'resolver') {
            $fatos += ['desfecho'=>$desfecho,'estornoConferido'=>$estornoConferido,'emQuarentena'=>(bool)$this->sql(
                'SELECT 1 FROM agb_devolucao_quarentena WHERE caso=UNHEX(?) FOR SHARE',[$id])->fetchColumn()];
        }
        $decisao = $this->anotarCaso($id,$lado,$operacao,$chave,$texto,$fatos,$desfecho,$quantidade);
        if ($operacao === 'assumir') {
            $this->sql("UPDATE agb_caso SET responsavel=?,status='em_atendimento' WHERE id=UNHEX(?)",[$this->pessoa['id'],$id]);
        } elseif ($operacao === 'devolver') {
            $this->exigir(!$this->sql('SELECT 1 FROM agb_devolucao_quarentena WHERE pedido=UNHEX(?) FOR SHARE',[$pedido])->fetchColumn(),
                409,'devolucaoRegistrada');
            $this->sql('INSERT INTO agb_devolucao_quarentena (pedido,caso,pacotes) VALUES (UNHEX(?),UNHEX(?),?)',[$pedido,$id,$quantidade]);
        } elseif ($operacao === 'resolver') {
            if (in_array($desfecho,['cancelado','estornado'],true)) {
                $atual = $this->sql('SELECT fase,pagamento,versao FROM agb_andamento_pedido WHERE pedido=UNHEX(?) FOR UPDATE',[$pedido])->fetch();
                $this->exigir((bool)$atual,409,'pedidoSemAceite');
                $recebido = in_array('receber',array_column($this->historicoPedido($pedido,true),'operacao'),true);
                $transicao = $desfecho === 'cancelado' ? 'cancelar' : 'estorno_integral';
                $this->gravarTransicaoPedido($atual + [
                    'ator'=>$this->pessoa['id'],'lado'=>$lado,'pedido'=>$pedido,'operacao'=>$transicao,
                    'chave'=>$chave,'recebido'=>$recebido,'caso'=>$id,'decisaoCaso'=>$decisao->id,
                ]);
            }
            $this->sql("UPDATE agb_caso SET status='resolvido' WHERE id=UNHEX(?)",[$id]);
            $this->enfileirarPedido($pedido,'fim_' . $id);
        }
    }

    private function operarSuporte(string $acao, array $dados): array
    {
        $conta = $this->pessoa['id'];
        $gestao = ($dados['gestao'] ?? false) === true;
        $banca = isset($dados['banca']) ? $this->idAtendimento($dados,'banca') : null;
        $this->exigir(!$gestao || !$banca,422,'campos');
        if ($gestao) {
            $op = $this->operador();
            $this->permitir('casosSuporte',$op['papel'] ?? '','administracao','',$this->elevado($op));
        } elseif ($banca) {
            $this->autorizarBanca($banca);
        }
        $lado = $gestao ? 'suporte' : ($banca ? 'banca' : 'comprador');
        $filtro = $gestao ? '1=1' : ($banca ? 'p.banca=UNHEX(?)' : 'p.comprador=?');
        $argumentos = $gestao ? [] : [$banca ?? $conta];
        if ($acao === 'casoAbrir') {
            $this->exigir(!$gestao);
            $pedido = $this->idAtendimento($dados,'pedido');
            $this->recurso = "pedido:$pedido";
            $tipo = $dados['tipo'] ?? '';
            $this->exigir(in_array($tipo,['retirada','cancelamento','pagamento','devolucao'],true),422,'campos');
            $this->exigir((bool)$this->sql("SELECT 1 FROM agb_pedido p WHERE p.id=UNHEX(?) AND $filtro FOR SHARE",
                [$pedido,...$argumentos])->fetchColumn(),404,'ausente');
            $id = $this->abrirCaso($pedido,$tipo,$lado,$this->idAtendimento($dados,'chave'),$this->notaCaso($dados));
            return ['id'=>$id];
        }
        if ($acao === 'casosListar') {
            $antes = $dados['antes'] ?? PHP_INT_MAX;
            $this->exigir(is_int($antes) && $antes > 0,422,'campos');
            if ($gestao) {
                // A fila mostra protocolos em andamento. O conteúdo exige atribuição.
                $filtro = "(c.status <> 'resolvido' OR c.responsavel=?)";
                $argumentos = [$conta];
            }
            $linhas = $this->sql(self::CASO . " WHERE $filtro AND c.numero<? ORDER BY c.numero DESC LIMIT 31",
                [...$argumentos,$antes])->fetchAll();
            $visiveis = array_slice($linhas,0,30);
            return ['casos'=>array_map(self::resumoCaso(...),$visiveis),'antes'=>count($linhas) > 30 ? end($visiveis)['numero'] : null];
        }
        $id = $this->idAtendimento($dados,'id');
        $this->recurso = "caso:$id";
        $busca = self::CASO . " WHERE c.id=UNHEX(?) AND $filtro";
        $valores = [$id,...$argumentos];
        $trava = $acao === 'casoRegistrar' ? ' FOR UPDATE OF c' : '';
        $caso = $this->sql($busca . $trava,$valores)->fetch();
        $this->exigir((bool)$caso,404,'ausente');
        if ($acao === 'casoRegistrar') {
            $this->exigir(!$gestao || $caso['responsavel'] === $conta || ($dados['operacao'] ?? '') === 'assumir');
            $this->registrarCaso($caso,$lado,$dados);
            $caso = $this->sql($busca . $trava,$valores)->fetch();
        }
        return $this->consultarCaso($caso,$lado);
    }
}
