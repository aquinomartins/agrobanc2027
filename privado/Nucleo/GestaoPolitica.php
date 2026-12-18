<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

final class GestaoPolitica
{
    public static function motivo(Contexto $c, array $f): string
    {
        if ($c->simulacao || $c->recurso !== 'mecanismos_homologacao' || $c->ator !== ($f['ator'] ?? null)
            || ($f['homologacao'] ?? false) !== true || ($f['elevado'] ?? false) !== true) {
            return 'acesso_negado';
        }
        $alvo = $f['versao'];
        $valida = $f['fim'] > $c->instante->getTimestamp();
        $integra = $f['conteudoIntegro'];
        $aprovada = $integra && ($f['assinaturaValida'] ?? false) === true;
        return match ([$f['papel'],$f['operacao']]) {
            ['mecanismo_autor','criar'] => $valida && $integra ? 'calculado' : 'versaoInvalida',
            ['mecanismo_analista','ensaiar'] => $valida && $integra && !$f['ensaiada'] ? 'calculado' : 'versaoInvalida',
            ['mecanismo_aprovador','aprovar'] => $f['autor'] === $c->ator ? 'autoaprovacao'
                : ($valida && $integra && $f['ensaiada'] && $f['ensaioValido'] && !$f['aprovador'] ? 'calculado' : 'versaoInvalida'),
            ['mecanismo_operador','ativar'] => $valida && $aprovada && $alvo !== $f['ativa']
                && $c->ator !== $f['autor'] && $c->ator !== $f['aprovador'] ? 'calculado' : 'versaoInvalida',
            ['mecanismo_operador','pausar'] => $f['ativa'] && $alvo === null ? 'calculado' : 'versaoInvalida',
            ['mecanismo_operador','reverter'] => $alvo === $f['anterior'] && $alvo !== $f['ativa']
                && ($alvo === null || ($valida && $aprovada && $c->ator !== $f['autor'] && $c->ator !== $f['aprovador']))
                ? 'calculado' : 'versaoInvalida',
            default => 'acesso_negado',
        };
    }
}
