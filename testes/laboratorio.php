<?php
declare(strict_types=1);

// Linux local, sem banco ou credenciais preexistentes. Nunca usar uma base do titular.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require __DIR__ . '/unidade.php';
chdir(dirname(__DIR__));
umask(0077);
$lab = sys_get_temp_dir() . '/agb-' . bin2hex(random_bytes(6));
mkdir($lab, 0700);
$processos = [];

function processo(array $cmd, bool $continuo = false): void
{
    global $lab, $processos;
    $log = ['file', "$lab/processos.log", 'a'];
    $p = proc_open($cmd, [['file', '/dev/null', 'r'], $log, $log], $pipes, $lab);
    if ($continuo) {
        $processos[] = $p;
    } else {
        conferir(proc_close($p) === 0, "execução de $cmd[0]");
    }
}

function aguardar(callable $pronto, string $prova): void
{
    for ($i = 0; $i < 150; $i++) {
        if ($pronto()) {
            return;
        }
        usleep(100000);
    }
    throw new RuntimeException("Tempo excedido em $prova");
}

function porta(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $porta = (int)explode(':', stream_socket_get_name($socket, false))[1];
    fclose($socket);
    return $porta;
}

function importar(string $arquivo): void
{
    global $lab, $pdo;
    // Arquivos locais conferidos, com múltiplas instruções. Consumir inclusive os SELECTs.
    $sql = file_get_contents("$lab/banco/$arquivo.sql");
    $stmt = $pdo->query($sql);
    do {
        if ($stmt->columnCount()) {
            $stmt->fetchAll();
        }
    } while ($stmt->nextRowset());
}

function gravarConfig(array $dados): void
{
    global $lab;
    file_put_contents("$lab/privado/config.php", '<?php return ' . var_export($dados, true) . ';');
}

function limpar(string $dir): void
{
    foreach (new FilesystemIterator($dir) as $item) {
        if (!$item->isLink() && $item->isDir()) {
            limpar($item->getPathname());
        } else {
            unlink($item->getPathname());
        }
    }
    rmdir($dir);
}

try {
    foreach (['privado', 'publico', 'banco'] as $pasta) {
        $zip = new ZipArchive();
        conferir($zip->open("entrega/$pasta-E01.zip") === true, "abrir $pasta");
        conferir($zip->extractTo("$lab/$pasta"), "extrair $pasta");
        $zip->close();
    }
    $versoes = json_decode(file_get_contents(__DIR__ . '/laboratorio.lock.json'), true, 8, JSON_THROW_ON_ERROR);
    $fixo = in_array('--fixado', $argv, true);
    if ($fixo) {
        conferir(PHP_VERSION === $versoes['php'], 'PHP do laboratório fixado');
        conferir(str_contains(shell_exec('lighttpd -v'), 'lighttpd/' . $versoes['lighttpd']), 'lighttpd fixado');
    }
    $base = getenv('MYSQL_BASE') ?: '/usr';
    $mysql = ['mysqld', '--no-defaults', "--basedir=$base", "--datadir=$lab/dados", '--skip-networking',
        '--mysqlx=OFF', '--secure-file-priv=NULL', "--socket=$lab/m.sock", "--pid-file=$lab/m.pid",
        '--skip-log-bin', '--innodb-buffer-pool-size=64M'];
    processo([...$mysql, '--initialize']);
    $admin = bin2hex(random_bytes(32));
    file_put_contents("$lab/primeiro.sql", "ALTER USER root@localhost IDENTIFIED BY '$admin';\n");
    processo([...$mysql, "--init-file=$lab/primeiro.sql"], true);
    aguardar(fn() => file_exists("$lab/m.sock") && file_exists("$lab/m.pid"), 'MySQL local');
    $dsn = "mysql:unix_socket=$lab/m.sock;charset=utf8mb4";
    $pdo = new PDO($dsn, 'root', $admin);
    unlink("$lab/primeiro.sql");
    unset($admin);
    $pdo->exec('CREATE DATABASE ensaio CHARACTER SET utf8mb4');
    $pdo->exec('USE ensaio');
    $senha = bin2hex(random_bytes(32));
    $pdo->exec('CREATE USER sonda@localhost IDENTIFIED BY ' . $pdo->quote($senha));
    [$versao, $edicao] = $pdo->query('SELECT VERSION(), @@version_comment')->fetch(PDO::FETCH_NUM);
    if (in_array('--mysql-8037', $argv, true)) {
        conferir($versao === $versoes['mysql_homologacao'] && $edicao === 'MySQL Community Server - GPL',
            'MySQL Community Server 8.0.37 para homologação');
    } else {
        conferir(str_starts_with($versao, '8.4.'), 'família MySQL de referência');
        conferir(!$fixo || $versao === $versoes['mysql'], 'MySQL fixado');
    }
    echo "MySQL $versao ($edicao) · PHP " . PHP_VERSION . ' · ' . PHP_INT_SIZE * 8 . " bits\n";
    require __DIR__ . '/banco.php';

    $porta = porta();
    $host = "127.0.0.1:$porta";
    $origem = "https://$host";
    $config = ['ambiente' => 'teste', 'dominio' => $host, 'chave' => bin2hex(random_bytes(24)),
        'servidor' => 'localhost', 'porta' => 3306, 'banco' => 'ensaio', 'usuario' => 'sonda', 'senha' => $senha];
    processo(['openssl', 'req', '-x509', '-newkey', 'rsa:2048', '-nodes', '-days', '1', '-subj', '/CN=Agrobanc Lab',
        '-addext', 'basicConstraints=critical,CA:TRUE', '-keyout', 'ca.key', '-out', 'ca.crt']);
    processo(['openssl', 'req', '-newkey', 'rsa:2048', '-nodes', '-subj', '/CN=127.0.0.1',
        '-keyout', 'local.key', '-out', 'local.csr']);
    file_put_contents("$lab/ext", "subjectAltName=IP:127.0.0.1,DNS:localhost\nextendedKeyUsage=serverAuth\nbasicConstraints=CA:FALSE\n");
    processo(['openssl', 'x509', '-req', '-in', 'local.csr', '-CA', 'ca.crt', '-CAkey', 'ca.key',
        '-CAcreateserial', '-days', '1', '-extfile', 'ext', '-out', 'local.crt']);
    $modulos = getenv('LIGHTTPD_MOD') ?: '/usr/lib/lighttpd';
    $cgi = trim(shell_exec('command -v php-cgi') ?? '');
    conferir(is_executable($cgi), 'php-cgi');
    $wrapper = "#!/bin/sh\n";
    foreach (['PHPRC', 'LD_LIBRARY_PATH'] as $variavel) {
        if (getenv($variavel)) {
            $wrapper .= "export $variavel=" . escapeshellarg(getenv($variavel)) . "\n";
        }
    }
    file_put_contents("$lab/correio", "#!/bin/sh\ncat > '$lab/caixa.txt'\n");
    chmod("$lab/correio", 0700);
    file_put_contents("$lab/cgi", $wrapper . 'exec ' . escapeshellarg($cgi)
        . " -d sendmail_path=$lab/correio -d pdo_mysql.default_socket=$lab/m.sock -d session.save_path=$lab -d error_log=$lab/api.log\n");
    chmod("$lab/cgi", 0700);
    file_put_contents("$lab/http.conf", <<<CONF
server.modules = ( "mod_openssl", "mod_cgi" )
server.bind = "127.0.0.1"
server.port = $porta
server.document-root = "$lab/publico"
ssl.engine = "enable"
ssl.pemfile = "$lab/local.crt"
ssl.privkey = "$lab/local.key"
cgi.assign = ( ".php" => "$lab/cgi" )
mimetype.assign = ( ".css" => "text/css", ".js" => "text/javascript" )
CONF);
    processo(['lighttpd', '-D', '-m', $modulos, '-f', "$lab/http.conf"], true);
    aguardar(fn() => (bool)@fsockopen('127.0.0.1', $porta), 'servidor HTTPS');
    $portaHttp = porta();
    $semTls = str_replace(["server.port = $porta", 'ssl.engine = "enable"'],
        ["server.port = $portaHttp", 'ssl.engine = "disable"'], file_get_contents("$lab/http.conf"));
    file_put_contents("$lab/sem-tls.conf", $semTls);
    processo(['lighttpd', '-D', '-m', $modulos, '-f', "$lab/sem-tls.conf"], true);
    aguardar(fn() => (bool)@fsockopen('127.0.0.1', $portaHttp), 'servidor HTTP');
    require __DIR__ . '/http.php';
    require __DIR__ . '/feira.php';
    require __DIR__ . '/contas.php';
    require __DIR__ . '/catalogo.php';
    require __DIR__ . '/demonstracao.php';
    require __DIR__ . '/comparacoes.php';
    require __DIR__ . '/atendimento.php';
    require __DIR__ . '/pedidos.php';
    require __DIR__ . '/retiradas.php';
    require __DIR__ . '/suporte.php';
    require __DIR__ . '/avisos.php';
    require __DIR__ . '/mecanismos.php';
    require __DIR__ . '/apresentacao.php';
    if (in_array('--navegador', $argv, true)) {
        // O navegador inicia um ensaio independente após as provas de limitação por IP via HTTP.
        $pdo->exec('DELETE FROM agb_limite');
        $pdo->exec('DELETE FROM ensaio_ficticio.agb_limite');
        require __DIR__ . '/navegador.php';
    } else {
        require __DIR__ . '/feira-direta.php';
    }
    conferir((int)$pdo->query('SELECT COUNT(*) FROM agb_e01_verificacao')->fetchColumn() === 1, 'sem resíduo');
    conferir(!str_contains(file_get_contents("$lab/api.log"), $senha)
        && !str_contains(file_get_contents("$lab/api.log"), $config['chave']), 'logs sem credenciais do ensaio');
    echo "OK · uma linha final e logs sem a chave ou senha do ensaio.\n";
} finally {
    unset($q, $app, $pdo);
    foreach (array_reverse($processos) as $p) {
        proc_terminate($p);
        proc_close($p);
    }
    limpar($lab);
}
