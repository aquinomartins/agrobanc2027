<?php
declare(strict_types=1);

namespace Agrobanc\Persistencia;

use PDO;
use InvalidArgumentException;

final class Conexao
{
    public static function abrir(#[\SensitiveParameter] array $config): PDO
    {
        $host = $config['servidor'] ?? null;
        $banco = $config['banco'] ?? null;
        $porta = $config['porta'] ?? null;
        if (!is_string($host) || !preg_match('/\A[a-zA-Z0-9_.-]+\z/', $host)
            || !is_string($banco) || !preg_match('/\A[a-zA-Z0-9_$-]+\z/', $banco)
            || !is_int($porta) || $porta < 1 || $porta > 65535
            || !is_string($config['usuario'] ?? null) || $config['usuario'] === ''
            || !is_string($config['senha'] ?? null) || $config['senha'] === '') {
            throw new InvalidArgumentException('Configuração de banco incompleta.');
        }
        $pdo = new PDO("mysql:host={$host};port={$porta};dbname={$banco};charset=utf8mb4",
            $config['usuario'], $config['senha'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_PERSISTENT => false,
                PDO::ATTR_TIMEOUT => 5,
                (PHP_VERSION_ID >= 80400 ? \Pdo\Mysql::ATTR_MULTI_STATEMENTS : PDO::MYSQL_ATTR_MULTI_STATEMENTS) => false,
            ]);
        $pdo->exec("SET SESSION time_zone = '+00:00'");
        return $pdo;
    }

    public static function produto(string $versao, string $edicao): string
    {
        $descricao = $versao . ' ' . $edicao;
        if (stripos($descricao, 'MariaDB') !== false) {
            return 'MariaDB';
        }
        // Nos pacotes Ubuntu, version_comment não contém o nome MySQL.
        if (stripos($edicao, 'MySQL') !== false
            || ($edicao === '(Ubuntu)' && preg_match('/^8\.\d+\.\d+-\d+ubuntu[.\d]+$/D', $versao))) {
            return 'MySQL';
        }
        return 'Servidor compatível a identificar';
    }
}
