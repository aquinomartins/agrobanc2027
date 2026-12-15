<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(dirname(__DIR__));

function rodar(string ...$args): void
{
    $p = proc_open([PHP_BINARY, ...$args], [STDIN, STDOUT, STDERR], $pipes);
    if (proc_close($p) !== 0) {
        throw new RuntimeException('Revisão interrompida.');
    }
}

foreach (['pdo_mysql', 'session', 'openssl', 'tokenizer', 'zip', 'json'] as $ext) {
    if (!extension_loaded($ext)) {
        throw new RuntimeException("Falta a extensão $ext.");
    }
}
if (PHP_VERSION_ID < 80300 || PHP_INT_SIZE !== 8) {
    throw new RuntimeException('Use PHP 8.3+ em 64 bits.');
}
foreach (['publico', 'privado', 'testes', 'ferramentas'] as $dir) {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $arquivo) {
        $nome = $arquivo->getPathname();
        if (!$arquivo->isFile() || $nome === 'privado/config.php' || !preg_match('/\.(php|js|css)$/D', $nome)) {
            continue;
        }
        $texto = file_get_contents($nome);
        if (!str_ends_with($texto, "\n") || preg_match('/[ \t]+$|^\t|\r/m', $texto)) {
            throw new RuntimeException("Confira espaços, LF e quebra final em $nome");
        }
        if ($arquivo->getExtension() !== 'php') {
            continue;
        }
        rodar('-l', $nome);
        if ($dir !== 'privado' && $dir !== 'publico') {
            continue;
        }
        foreach (PhpToken::tokenize($texto, TOKEN_PARSE) as $token) {
            if ($token->is([T_EVAL, T_INCLUDE, T_INCLUDE_ONCE, '`'])
                || ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED])
                && in_array(strtolower(ltrim($token->text, '\\')), [
                    'shell_exec', 'exec', 'system', 'passthru', 'proc_open', 'popen', 'unserialize', 'phpinfo',
                ], true) && !($token->text === 'exec' && $nome === 'privado/Persistencia/Conexao.php'))) {
                throw new RuntimeException("Revisar execução dinâmica em $nome linha $token->line");
            }
        }
    }
}
if (is_file('plano/escopo.json')) {
    rodar('ferramentas/verificar_plano.php');
} elseif (!in_array('--sem-caderno', $argv, true)) {
    throw new RuntimeException('Falta o plano local do titular.');
} else {
    echo "Caderno privado ausente. Verificação de escopo pendente fora do CI público.\n";
}
rodar('ferramentas/pacotes.php');
rodar('ferramentas/www.php');
rodar('testes/laboratorio.php', ...array_values(array_intersect($argv, ['--navegador', '--fixado', '--gerador', '--mysql-8037'])));
