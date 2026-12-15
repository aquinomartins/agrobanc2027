<?php
declare(strict_types=1);

use Agrobanc\Feira\Catalogo;
use Agrobanc\Http\Falha;
use Agrobanc\Persistencia\Conexao;

require_once __DIR__ . '/../Http/Falha.php';
require_once __DIR__ . '/../Nucleo/carregar.php';
require_once __DIR__ . '/../Persistencia/Conexao.php';
require_once __DIR__ . '/Catalogo.php';
require_once __DIR__ . '/formatar.php';

function abrirFeira(string $arquivo): Catalogo
{
    $pasta = realpath(require $arquivo);
    $web = realpath($_SERVER['DOCUMENT_ROOT']);
    if (!$pasta || !$web || str_starts_with($pasta . '/', $web . '/')) {
        throw new RuntimeException();
    }
    $config = require $pasta . '/Feira/config.php';
    if (($config['dominio'] ?? null) !== ($_SERVER['HTTP_HOST'] ?? '')) {
        throw new Falha(421, 'origem', 'Endereço da feira inválido.');
    }
    return new Catalogo(Conexao::abrir($config));
}
