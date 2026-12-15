<?php
declare(strict_types=1);

namespace Agrobanc\Configuracao;

use Agrobanc\Http\Falha;

final class Ambiente
{
    public static function sonda(): array
    {
        $arquivo = __DIR__ . '/../config.php';
        if (!is_file($arquivo) || is_link($arquivo) || !is_readable($arquivo)) {
            throw new Falha(503, 'configuracao', 'Confira config.php na pasta privada e as permissões de leitura.');
        }
        $data = filemtime($arquivo);
        if (!$data || $data > time() || time() >= $data + 172800) {
            throw new Falha(403, 'janela', 'Janela de 48 horas inválida. Gere outra chave e salve a configuração privada.');
        }
        $c = require $arquivo;
        if (!is_array($c) || !in_array($c['ambiente'] ?? null, ['desenvolvimento', 'teste', 'homologacao'], true)
            || !is_string($c['chave'] ?? null) || !preg_match('/\A[0-9a-f]{48}\z/', $c['chave'])
            || !is_string($c['dominio'] ?? null) || !preg_match('/\A[a-z0-9.-]+(:[0-9]{1,5})?\z/', $c['dominio'])
            || in_array(rtrim(explode(':', $c['dominio'])[0], '.'), ['agrobanc.com.br', 'www.agrobanc.com.br'], true)) {
            throw new Falha(503, 'configuracao', 'Confira o ambiente de teste, o domínio e a chave na configuração privada.');
        }
        return $c;
    }
}
