<?php
declare(strict_types=1);

namespace Agrobanc\Http;

use Agrobanc\Aplicacao\Sonda;
use Agrobanc\Configuracao\Ambiente;

final class Controlador
{
    public static function atender(): array
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            header('Allow: POST');
            throw new Falha(405, 'metodo', 'Abra a página de verificação.');
        }
        if (!in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true)) {
            throw new Falha(403, 'https', 'O PHP não confirmou HTTPS. Confira o certificado e o painel.');
        }
        $c = Ambiente::sonda();
        $dados = Entrada::validar($c['dominio']);
        $resultado = Sonda::executar($c, $dados);
        if (session_status() === PHP_SESSION_ACTIVE && !session_write_close()) {
            throw new Falha(503, 'sessao_php', 'Falha ao salvar a sessão. Confira as permissões.');
        }
        return $resultado;
    }
}
