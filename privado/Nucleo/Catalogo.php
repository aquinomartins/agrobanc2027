<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

final class Catalogo
{
    public static function permitido(Contexto $c, array $f): bool
    {
        if ($c->simulacao || ($f['autorizado'] ?? false) !== true) {
            return false;
        }
        return match ($f['operacao'] ?? '') {
            'regiao', 'categoria', 'referencia', 'habilitar', 'solicitar', 'banca', 'foto', 'rascunho', 'pausar' => true,
            'estoque' => is_int($f['saldo'] ?? null) && $f['saldo'] >= ($f['comprometido'] ?? 0) && $f['saldo'] <= 1000000,
            'publicar' => ($f['banca'] ?? null) === 'habilitada' && ($f['regiao'] ?? false) === true
                && ($f['completa'] ?? false) === true && $f['saldo'] >= $f['minimo']
                && $f['limite'] > $c->instante->getTimestamp(),
            default => false,
        };
    }
}
