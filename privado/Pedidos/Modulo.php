<?php
declare(strict_types=1);

namespace Agrobanc\Pedidos;

use Agrobanc\Atendimento\Cotacao;
use Agrobanc\Feira\Entrada;
use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;

require_once __DIR__ . '/../Feira/Entrada.php';
require_once __DIR__ . '/Retirada.php';
require_once __DIR__ . '/Indicadores.php';

final class RevisaoPedido extends \RuntimeException
{
    public function __construct(public readonly array $cotacao)
    {
        parent::__construct('A oferta mudou durante o aceite.');
    }
}

trait Modulo
{
    use Retirada, Indicadores;

    private const PEDIDOS = ['pedidoRevisar','pedidoConsultar','pedidoConfirmar','pedidosListar','pedidoAuditar','pedidoTransicao','pedidoIndicadores'];

    private const INTENCAO = 'SELECT HEX(i.id) AS intencao, i.termos, LOWER(HEX(i.resumo)) AS resumo,
        UNIX_TIMESTAMP(i.expira) AS validade, LOWER(HEX(i.solicitacao)) AS solicitacao,
        HEX(p.id) AS pedido, p.criado, p.numero, ap.fase, ap.pagamento, ap.versao
        FROM agb_intencao i LEFT JOIN agb_pedido p ON p.intencao=i.id
        LEFT JOIN agb_andamento_pedido ap ON ap.pedido=p.id';

    private function resumoCompra(array $termos): string
    {
        return hash('sha256', json_encode($termos, JSON_THROW_ON_ERROR));
    }

    private function origemCompra(string $id, int $revisao, ?string $par): array
    {
        if ($par === null) {
            return ['origem'=>'direta','comparacao'=>null];
        }
        try {
            $sessao = Entrada::sessao(false);
        } catch (Falha) {
            return ['origem'=>'indeterminada','comparacao'=>null];
        }
        $m = $this->sql('SELECT memoria FROM agb_comparacao WHERE id=UNHEX(?) AND sessao=UNHEX(?)
            AND criada>=UTC_TIMESTAMP()-INTERVAL 1 DAY', [$par,$sessao])->fetchColumn();
        if ($m) {
            $d = Motor::reproduzir($m, $par);
            if (in_array($id, $d->valores['ordem'], true)) {
                $oferta = array_column(json_decode($m, true, 32, JSON_THROW_ON_ERROR)['fatos']['ofertas'], null, 'id')[$id];
                if ($oferta['revisao'] === $revisao) {
                    return ['origem'=>'comparacao','comparacao'=>$par];
                }
            }
        }
        return ['origem'=>'indeterminada','comparacao'=>null];
    }

    private static function mostrarIntencao(array $linha): array
    {
        $dados = array_intersect_key($linha, array_flip(['intencao','pedido','resumo','validade','criado']))
            + ['termos' => json_decode($linha['termos'], true, 16, JSON_THROW_ON_ERROR)];
        return $linha['pedido'] ? $dados + ['fase'=>$linha['fase'],'pagamento'=>$linha['pagamento'],'versao'=>$linha['versao']] : $dados;
    }

    private function revisarPedido(array $dados, string $comprador): array
    {
        $oferta = $this->idAtendimento($dados, 'oferta');
        $chave = $this->idAtendimento($dados, 'chave');
        $revisao = $dados['revisao'] ?? null;
        $pacotes = $dados['pacotes'] ?? null;
        $modalidade = $dados['modalidade'] ?? '';
        $par = isset($dados['par']) ? Entrada::id($dados['par']) : null;
        $this->exigir(is_int($revisao) && is_int($pacotes) && is_string($modalidade), 422, 'campos');
        $solicitacao = $this->resumoCompra(compact('oferta','revisao','pacotes','modalidade','par'));
        $this->recurso = "oferta:$oferta";
        $repetida = $this->sql(self::INTENCAO . ' WHERE i.comprador=? AND i.chave=UNHEX(?)', [$comprador,$chave])->fetch();
        if ($repetida) {
            $this->exigir(hash_equals($repetida['solicitacao'], $solicitacao), 409, 'chaveUsada');
            return self::mostrarIntencao($repetida);
        }
        $cotacao = (new Cotacao($this->db))->calcular($oferta, compact('revisao','pacotes','modalidade'), $comprador);
        $this->exigir($cotacao['compraDireta'] && $modalidade === 'retirada' && $cotacao['total'] !== null, 409, 'compraIndisponivel');
        $termos = Cotacao::termos($cotacao) + ['beneficio'=>0] + $this->origemCompra($oferta,$revisao,$par);
        $resumo = $this->resumoCompra($termos);
        $intencao = strtoupper(bin2hex(random_bytes(16)));
        $this->sql('INSERT INTO agb_intencao VALUES (UNHEX(?),?,UNHEX(?),UNHEX(?),UNHEX(?),?,?,UNHEX(?),UNHEX(?),FROM_UNIXTIME(?))',
            [$intencao,$comprador,$chave,$solicitacao,$oferta,$revisao,json_encode($termos, JSON_THROW_ON_ERROR),
                $resumo,$cotacao['decisao'],$cotacao['validade']]);
        return compact('intencao','resumo') + ['validade'=>$cotacao['validade'],'pedido'=>null,'criado'=>null,'termos'=>$termos];
    }

    private function confirmarPedido(array $dados, array $linha, string $comprador): array
    {
        $resumo = $dados['resumo'] ?? '';
        $this->exigir(!array_diff_key($dados, array_flip(['acao','id','resumo']))
            && is_string($resumo) && hash_equals($linha['resumo'], $resumo), 409, 'chaveUsada');
        if ($linha['pedido']) {
            return self::mostrarIntencao($linha);
        }
        $this->exigir(time() < $linha['validade'], 409, 'intencaoExpirada');
        $termos = json_decode($linha['termos'], true, 16, JSON_THROW_ON_ERROR);
        $lote = $termos['lote'];
        $banca = $termos['banca'];
        $id = $termos['id'];
        $revisao = $termos['revisao'];
        $pacotes = $termos['pacotes'];
        // A ordem dos bloqueios acompanha publicação e ajuste de estoque.
        $this->sql('SELECT banca FROM agb_banca_perfil WHERE banca=UNHEX(?) FOR SHARE', [$banca]);
        $revisaoPublicada = $this->sql('SELECT revisao FROM agb_publicacao WHERE oferta_id=UNHEX(?) FOR SHARE', [$id])->fetchColumn();
        $this->exigir(is_int($revisaoPublicada), 409, 'alterado');
        $livre = $this->sql('SELECT saldo-comprometido FROM agb_estoque WHERE lote=UNHEX(?) FOR UPDATE', [$lote])->fetchColumn();
        $this->exigir(is_int($livre) && $livre >= $pacotes, 409, 'saldoCotacao');
        $this->exigir(!$this->loteComOcorrencia($lote),409,'loteBloqueado');
        try {
            $cotacao = (new Cotacao($this->db))->calcular($id, ['revisao'=>$revisaoPublicada] + $termos, $comprador, true);
        } catch (Falha $erro) {
            if (in_array($erro->codigo, ['alterado','ofertaIndisponivel','quantidadeCotacao'], true)) {
                throw new Falha(409, 'alterado', '');
            }
            throw $erro;
        }
        $origem = array_intersect_key($termos, array_flip(['origem','comparacao']));
        $atual = Cotacao::termos($cotacao) + ['beneficio'=>0] + $origem;
        if (!hash_equals($resumo, $this->resumoCompra($atual))) {
            throw new RevisaoPedido($cotacao);
        }
        $recurso = "oferta:$id";
        $agora = new DateTimeImmutable();
        $motor = new Motor([new Politica($recurso, 0, 253402300799, 0, 0)]);
        $semCampanha = ['campanhaAtiva'=>false];
        $incentivo = $motor->pedir(Tipo::Incentivo, $comprador, $recurso, $revisao, $agora, $semCampanha);
        $intencao = $linha['intencao'];
        $fatos = compact('comprador','intencao','termos','resumo','livre') + ['expira'=>$linha['validade'],
            'preco'=>$cotacao['decisao'], 'incentivo'=>$incentivo->id,'beneficio'=>$incentivo->valores['beneficio'] ?? null];
        $d = $motor->pedir(Tipo::Aceite, $comprador, $recurso, $revisao, $agora, $fatos);
        $this->exigir($d->permitida, 409, 'alterado');
        $pedido = strtoupper(bin2hex(random_bytes(16)));
        $this->sql('INSERT INTO agb_pedido (id,intencao,comprador,banca,comparacao,origem,decisao,memoria,incentivo,memoria_incentivo)
            VALUES (UNHEX(?),UNHEX(?),?,UNHEX(?),UNHEX(?),?,UNHEX(?),?,UNHEX(?),?)',
            [$pedido,$intencao,$comprador,$banca,$origem['comparacao'],$origem['origem'],$d->id,$motor->memoria($d,$fatos),
                $incentivo->id,$motor->memoria($incentivo,$semCampanha)]);
        $this->exigir($this->sql('UPDATE agb_estoque SET comprometido=comprometido+? WHERE lote=UNHEX(?) AND saldo-comprometido>=?',
            [$pacotes,$lote,$pacotes])->rowCount() === 1, 409, 'saldoCotacao');
        $this->sql('INSERT INTO agb_compromisso (pedido,lote,pacotes) VALUES (UNHEX(?),UNHEX(?),?)', [$pedido,$lote,$pacotes]);
        $this->sql('INSERT INTO agb_andamento_pedido (pedido) VALUES (UNHEX(?))',[$pedido]);
        $this->enfileirarPedido($pedido,'pedido_confirmado');
        $linha['fase'] = 'confirmado';
        $linha['pagamento'] = 'pendente';
        $linha['versao'] = 1;
        $linha['pedido'] = $pedido;
        $linha['criado'] = $this->sql('SELECT criado FROM agb_pedido WHERE id=UNHEX(?)', [$pedido])->fetchColumn();
        return self::mostrarIntencao($linha);
    }

    private function operarPedidos(string $acao, array $dados): array
    {
        $comprador = $this->pessoa['id'];
        if ($acao === 'pedidoRevisar') {
            return $this->revisarPedido($dados,$comprador);
        }
        if ($acao === 'pedidoIndicadores') {
            return $this->indicadoresPedido($dados);
        }
        if ($acao === 'pedidoAuditar') {
            $op = $this->operador();
            $this->permitir('pedidoAuditar', $op['papel'] ?? '', 'administracao', '', $this->elevado($op));
            $pedido = $this->idAtendimento($dados,'id');
            $this->recurso = "pedido:$pedido";
            $r = $this->sql('SELECT LOWER(HEX(decisao)) decisao, memoria, LOWER(HEX(incentivo)) incentivo,
                memoria_incentivo, origem, LOWER(HEX(comparacao)) comparacao FROM agb_pedido WHERE id=UNHEX(?)', [$pedido])->fetch();
            $this->exigir((bool)$r, 404, 'ausente');
            $d = Motor::reproduzir($r['memoria'],$r['decisao']);
            return compact('pedido') + ['aceite'=>$d, 'incentivo'=>Motor::reproduzir($r['memoria_incentivo'],$r['incentivo']),
                'origem'=>$r['origem'], 'comparacao'=>$r['comparacao'], 'transicoes'=>$this->auditarRetirada($pedido)];
        }
        $banca = isset($dados['banca']) ? $this->idAtendimento($dados, 'banca') : null;
        if ($banca !== null) {
            $this->exigir($acao !== 'pedidoConfirmar');
            $this->autorizarBanca($banca);
        }
        $where = $banca ? 'p.banca=UNHEX(?)' : 'i.comprador=?';
        $titular = $banca ?? $comprador;
        if ($acao === 'pedidosListar') {
            $antes = $dados['antes'] ?? PHP_INT_MAX;
            $this->exigir(is_int($antes) && $antes > 0, 422, 'campos');
            $linhas = $this->sql(self::INTENCAO . " WHERE $where AND p.numero<? ORDER BY p.numero DESC LIMIT 31", [$titular,$antes])->fetchAll();
            $visiveis = array_slice($linhas,0,30);
            return ['pedidos'=>array_map(self::mostrarIntencao(...),$visiveis),
                'antes'=>count($linhas) > 30 ? end($visiveis)['numero'] : null];
        }
        $intencao = $this->idAtendimento($dados,'id');
        $this->recurso = "intencao:$intencao";
        // A identificação no início da transação mantém bloqueada a conta compradora.
        $linha = $this->sql(self::INTENCAO . " WHERE i.id=UNHEX(?) AND $where", [$intencao,$titular])->fetch();
        $this->exigir((bool)$linha, 404, 'ausente');
        $lado = $banca ? 'banca' : 'comprador';
        return match ($acao) {
            'pedidoConfirmar' => $this->confirmarPedido($dados,$linha,$comprador),
            'pedidoTransicao' => $this->operarRetirada($dados,$linha,$lado),
            default => $this->projetarRetirada($linha,$lado),
        };
    }
}
