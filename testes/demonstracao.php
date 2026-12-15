<?php
declare(strict_types=1);

$ds = proc_open([PHP_BINARY, __DIR__ . '/../ferramentas/demonstrar-bancas.php'],
    [['file', '/dev/null', 'r'], ['file', "$lab/banco/demonstracao.sql", 'w'], STDERR], $pipes);
conferir(proc_close($ds) === 0, 'gerador de dados fictícios');
$pdo->exec('CREATE DATABASE ensaio_ficticio CHARACTER SET utf8mb4');
try {
    $pdo->exec('USE ensaio_ficticio');
    foreach (['migracoes/001_fundacao', 'migracoes/002_revisoes', '003', '004', '005'] as $arquivo) {
        importar($arquivo);
    }
    importar('demonstracao');
    conferir($pdo->query('SELECT COUNT(*) FROM agb_oferta')->fetchColumn() === 9, 'nove ofertas fictícias');
    conferir($pdo->query('SELECT COUNT(*) FROM agb_conta WHERE ativa=1')->fetchColumn() === 0, 'sem login de demonstração');
    conferir($pdo->query('SELECT COUNT(*) FROM agb_produto_referencia')->fetchColumn() === 3, 'três produtos');
    $d = (new Agrobanc\Feira\Catalogo($pdo))->feira(
        new Agrobanc\Nucleo\Motor([new Agrobanc\Nucleo\Politica('feira', 0, 253402300799, 500, 0)]), '', 'preco', 0, 1);
    conferir(count($d['pares']) === 3 && count($d['pares'][0]['itens']) === 2, 'feira com dados fictícios');
    importar('demonstracao');
    conferir($pdo->query('SELECT @e04_base_vazia')->fetchColumn() === 0
        && $pdo->query('SELECT COUNT(*) FROM agb_oferta')->fetchColumn() === 9, 'repetição sem efeitos');
    echo "OK · E04 · demonstração isolada com três produtos e nove ofertas, repetição sem duplicação.\n";
} finally {
    $pdo->exec('USE ensaio');
}
