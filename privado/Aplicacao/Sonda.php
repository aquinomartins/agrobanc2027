<?php
declare(strict_types=1);

namespace Agrobanc\Aplicacao;

use Agrobanc\Acesso\Sessao;
use Agrobanc\Homologacao\Diagnostico;

final class Sonda
{
    public static function executar(#[\SensitiveParameter] array $c, #[\SensitiveParameter] array $dados): array
    {
        $acao = $dados['acao'];
        Sessao::abrir();
        if ($acao === 'preparar') {
            return Sessao::preparar();
        }
        Sessao::validarCsrf();
        if ($acao === 'entrar') {
            return Sessao::entrar($dados['chave'], $c);
        }
        Sessao::autorizar($c, $acao);
        if ($acao === 'sair') {
            return Sessao::sair();
        }
        session_write_close();
        return Diagnostico::executar($c);
    }
}
