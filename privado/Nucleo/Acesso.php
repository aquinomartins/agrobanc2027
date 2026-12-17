<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

// Só recebe fatos do servidor, relidos na transação da operação.
final class Acesso
{
    public static function permitido(Contexto $c, array $f): bool
    {
        if ($c->simulacao || ($f['ator'] ?? null) !== $c->ator || ($f['ativo'] ?? null) !== true
            || ($f['recurso'] ?? null) !== $c->recurso || ($f['geracao'] ?? null) !== $c->revisao) {
            return false;
        }
        $papel = $f['papel'] ?? '';
        $acao = $f['operacao'] ?? '';
        if ($papel === 'comprador') {
            return $c->recurso === 'conta:' . $c->ator && in_array($acao, ['perfil', 'seguranca', 'direitos'], true);
        }
        if (in_array($papel, ['titular', 'atendente'], true)) {
            return preg_match('/^banca:[A-F0-9]{32}$/D', $c->recurso)
                && $c->recurso === 'banca:' . ($f['vinculo'] ?? '')
                && ($acao === 'consultar' || ($papel === 'titular' && $acao === 'editar'));
        }
        return ($f['segundoFator'] ?? false) === true && $c->recurso === 'administracao'
            && in_array($acao, match ($papel) {
                'privacidade' => ['painel', 'solicitacoes', 'responder'],
                'auditoria' => ['painel', 'auditoria', 'comparacaoAuditar', 'pedidoAuditar', 'pedidoIndicadores', 'resultadosOperacao',
                    'mecanismoPainel', 'mecanismoSimularVigente', 'mecanismoVerEnsaio', 'mecanismoAuditar'],
                'acessos' => ['painel', 'operadores', 'retirar'],
                'moderacao' => ['painel', 'moderar_catalogo'],
                'suporte' => ['painel','casosSuporte','operarAvisos'],
                'mecanismo_autor' => ['painel','mecanismoPainel','mecanismoCriar','mecanismoSimularVigente','mecanismoVerEnsaio'],
                'mecanismo_analista' => ['painel','mecanismoPainel','mecanismoEnsaiar','mecanismoSimularVigente','mecanismoVerEnsaio'],
                'mecanismo_aprovador' => ['painel','mecanismoPainel','mecanismoAprovar','mecanismoSimularVigente','mecanismoVerEnsaio'],
                'mecanismo_operador' => ['painel','mecanismoPainel','mecanismoAtivar','mecanismoPausar','mecanismoReverter','mecanismoSimularVigente','mecanismoVerEnsaio'],
                default => [],
            }, true);
    }
}
