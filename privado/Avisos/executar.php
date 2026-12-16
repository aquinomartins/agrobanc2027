<?php
declare(strict_types=1);

use Agrobanc\Avisos\Processador;
use Agrobanc\Persistencia\Conexao;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/Processador.php';
require_once __DIR__ . '/../Persistencia/Conexao.php';

try {
    $db = Conexao::abrir(require __DIR__ . '/../Contas/config.php');
    $db->beginTransaction();
    $resultado = (new Processador($db))->processar();
    $db->commit();
    echo json_encode($resultado, JSON_THROW_ON_ERROR) . PHP_EOL;
    exit($resultado['falhas'] ? 1 : 0);
} catch (Throwable $erro) {
    if (isset($db) && $db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Agrobanc avisos ' . get_class($erro) . PHP_EOL);
    exit(1);
}
