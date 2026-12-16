<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

final class ExcecaoPedido
{
    public static function motivo(Contexto $c, array $f): string
    {
        if ($c->simulacao || $c->ator !== ($f['ator'] ?? null) || $c->recurso !== 'caso:' . ($f['caso'] ?? '')
            || ($f['autorizado'] ?? false) !== true || !in_array($f['lado'] ?? '', ['comprador','banca','suporte'], true)) {
            return 'caso_negado';
        }
        $aberto = ($f['estado'] ?? '') !== 'resolvido';
        $permitida = match ($f['operacao'] ?? '') {
            'abrir' => in_array($f['lado'], ['comprador','banca'], true) && ($f['estado'] ?? '') === 'novo',
            'assumir' => $f['lado'] === 'suporte' && $aberto && ($f['atribuivel'] ?? false) === true,
            'comentar' => $aberto && ($f['lado'] !== 'suporte' || ($f['atribuido'] ?? false) === true),
            'devolver' => $aberto && $f['lado'] === 'banca' && ($f['tipo'] ?? '') === 'devolucao'
                && ($f['saiu'] ?? false) === true && ($f['quantidade'] ?? 0) > 0
                && $f['quantidade'] <= ($f['pacotes'] ?? 0),
            'resolver' => $aberto && $f['lado'] === 'suporte' && ($f['atribuido'] ?? false) === true
                && in_array($f['desfecho'] ?? '', ['orientado','cancelado','estornado','devolucao_avaliada'],true)
                && (($f['desfecho'] ?? '') !== 'estornado' || ($f['estornoConferido'] ?? false) === true)
                && (($f['desfecho'] ?? '') !== 'devolucao_avaliada' || ($f['emQuarentena'] ?? false) === true),
            default => false,
        };
        return $permitida ? 'calculado' : 'caso_negado';
    }
}
