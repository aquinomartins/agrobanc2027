<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

final class Conciliacao
{
    public static function acoes(string $lado, string $fase, string $pagamento, bool $recebido = false): array
    {
        $acoes = match ([$lado, $fase]) {
            ['banca','confirmado'] => ['preparar'],
            ['banca','preparo'] => ['pronto'],
            ['banca','pronto'] => ['saida'],
            ['comprador','entregue'] => $recebido ? [] : ['receber'],
            default => [],
        };
        if ($lado === 'banca' && $pagamento === 'pendente' && in_array($fase, ['pronto','entregue'], true)) {
            $acoes[] = 'pagamento';
        }
        if (in_array($lado, ['comprador','banca'], true) && $pagamento === 'pendente'
            && in_array($fase, ['confirmado','preparo','pronto'], true)) {
            $acoes[] = 'cancelar';
        }
        return $acoes;
    }

    public static function motivo(Contexto $c, array $f): string
    {
        if ($c->simulacao || $c->ator !== ($f['ator'] ?? null) || $c->recurso !== 'pedido:' . ($f['pedido'] ?? '')
            || $c->revisao !== ($f['versao'] ?? null) || !isset($f['lado'],$f['fase'],$f['pagamento'],$f['operacao'])
            || !in_array($f['operacao'], self::acoes($f['lado'], $f['fase'], $f['pagamento'], $f['recebido'] ?? false), true)) {
            return 'transicao_negada';
        }
        if (in_array($f['operacao'], ['cancelar','saida'], true)
            && (($f['compromisso'] ?? null) !== 'ativo' || !is_int($f['pacotes'] ?? null) || $f['pacotes'] < 1
                || $f['pacotes'] > ($f['comprometido'] ?? 0) || $f['comprometido'] > ($f['saldo'] ?? -1))) {
            return 'estoque_inconsistente';
        }
        return 'calculado';
    }

    public static function efeito(array $f): array
    {
        $operacao = $f['operacao'];
        $fase = match ($operacao) {
            'preparar' => 'preparo',
            'pronto' => 'pronto',
            'saida' => 'entregue',
            'cancelar' => 'cancelado',
            default => $f['fase'],
        };
        $pagamento = $operacao === 'pagamento' ? 'declarado' : $f['pagamento'];
        $recebido = ($f['recebido'] ?? false) || $operacao === 'receber';
        if ($fase === 'entregue' && $recebido && $pagamento === 'declarado') {
            $fase = 'concluido';
        }
        $efeitoEstoque = match ($operacao) {
            'saida' => 'baixado',
            'cancelar' => 'liberado',
            default => null,
        };
        return compact('fase','pagamento','recebido','efeitoEstoque') + ['versao'=>$f['versao']+1];
    }
}
