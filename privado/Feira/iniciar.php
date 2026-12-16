<?php
declare(strict_types=1);

use Agrobanc\Feira\Catalogo;
use Agrobanc\Http\Falha;
use Agrobanc\Feira\Comparacoes;
use Agrobanc\Persistencia\Conexao;

require_once __DIR__ . '/../Http/Falha.php';
require_once __DIR__ . '/../Nucleo/carregar.php';
require_once __DIR__ . '/../Persistencia/Conexao.php';
require_once __DIR__ . '/Catalogo.php';
require_once __DIR__ . '/formatar.php';
require_once __DIR__ . '/Descoberta.php';
require_once __DIR__ . '/Vista.php';
require_once __DIR__ . '/Comparacoes.php';
require_once __DIR__ . '/Entrada.php';
require_once __DIR__ . '/Filtros.php';

function conectarFeira(string $arquivo): PDO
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
    return Conexao::abrir($config);
}

function abrirFeira(string $arquivo): Catalogo
{
    return new Catalogo(conectarFeira($arquivo));
}

function abrirComparacoes(string $arquivo): Comparacoes
{
    return new Comparacoes(conectarFeira($arquivo));
}
