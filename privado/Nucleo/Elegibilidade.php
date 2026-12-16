<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

use DateTimeImmutable;
use DateTimeZone;

final class Elegibilidade
{
    public static function variedade(string $texto): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto)), 'UTF-8');
    }

    public static function dia(int $retirada): int
    {
        $hora = (new DateTimeImmutable('@' . $retirada))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
        return (int)$hora->format('w') + 1;
    }

    public static function motivo(array $f, int $instante): string
    {
        $o = $f['oferta'] ?? null;
        $r = $f['restricoes'] ?? null;
        if (!is_array($o) || !is_array($r)) {
            return 'fatos_incompletos';
        }
        if (!$o['publicavel'] || $o['retirada'] <= $instante || $o['limite'] <= $instante) {
            return 'fora_da_janela';
        }
        if ($r['regiao'] !== '' && $r['regiao'] !== $o['regiao_id']) {
            return 'outra_regiao';
        }
        if (!in_array($o['unidade'], ['g', 'ml', 'un'], true) || $o['conteudo'] <= 0 || $o['preco'] <= 0
            || $o['variedade'] === '' || $o['minimo'] <= 0) {
            return 'medida_ou_variedade_ausente';
        }
        if ($r['unidade'] !== '' && $r['unidade'] !== $o['unidade']) {
            return 'dimensao_incompativel';
        }
        if ($r['variedade'] !== '' && $r['variedade'] !== $o['variedade']) {
            return 'variedade_incompativel';
        }
        if ($r['dia'] !== 0 && $r['dia'] !== self::dia($o['retirada'])) {
            return 'outro_dia';
        }
        if ($r['semAcucar'] && $o['acucar'] !== 'sem') {
            return $o['acucar'] === 'com' ? 'acucar_declarado' : 'acucar_desconhecido';
        }
        if ($r['precoMax'] !== 0 && $r['precoMax'] < $o['preco']) {
            return 'acima_do_preco';
        }
        $pagamento = Precos::calcular($o);
        if (!$pagamento['disponivel']) {
            return 'saldo_insuficiente';
        }
        if ($r['modalidade'] === 'entrega') {
            return $o['modalidade'] === 'entrega_a_combinar' ? 'frete_a_combinar' : 'sem_entrega';
        }
        return 'calculado';
    }
}
