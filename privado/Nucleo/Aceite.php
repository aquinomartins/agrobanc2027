<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

final class Aceite
{
    public static function motivo(Contexto $contexto, array $fatos): string
    {
        $termos = $fatos['termos'] ?? [];
        if ($contexto->simulacao || $contexto->ator !== ($fatos['comprador'] ?? null)
            || $contexto->recurso !== 'oferta:' . ($termos['id'] ?? '')
            || $contexto->revisao !== ($termos['revisao'] ?? null)
            || !isset($fatos['intencao'], $fatos['resumo'], $fatos['preco'], $fatos['incentivo'])
            || ($termos['compraDireta'] ?? false) !== true || ($termos['modalidade'] ?? '') !== 'retirada'
            || ($fatos['beneficio'] ?? null) !== 0 || ($termos['total'] ?? 0) <= 0) {
            return 'aceite_negado';
        }
        $agora = $contexto->instante->getTimestamp();
        if ($agora >= $fatos['expira'] || $agora >= $termos['limite']
            || !hash_equals($fatos['resumo'], hash('sha256', json_encode($termos, JSON_THROW_ON_ERROR)))) {
            return 'rever_termos';
        }
        return $termos['pacotes'] >= $termos['minimo'] && $termos['pacotes'] <= $fatos['livre']
            ? 'calculado' : 'saldo_insuficiente';
    }
}
