<?php
declare(strict_types=1);

namespace Agrobanc\Homologacao;

use PDO;
use Agrobanc\Persistencia\Conexao;
use RuntimeException;
use Throwable;

final class Diagnostico
{
    /** A compatibilidade da sonda não certifica o servidor para produção. */
    public static function verificarBanco(string $versao, string $edicao): array
    {
        $tipo = Conexao::produto($versao, $edicao);
        preg_match('/^(\d+\.\d+\.\d+)(?:[-+].*)?$/D', $versao, $partes);
        $numero = $partes[1] ?? '?';
        if ($tipo === 'MySQL' && str_starts_with($numero, '8.4.')) {
            return ['ok' => true, 'texto' => "MySQL $numero. Família de referência."];
        }
        if ($versao === '8.0.37' && $edicao === 'MySQL Community Server - GPL') {
            return ['ok' => true, 'texto' => 'MySQL 8.0.37 Community. Testado para a E01. Confirme o suporte e as atualizações com o provedor.'];
        }
        return ['ok' => false, 'texto' => "$tipo $numero. Confirme a edição no phpMyAdmin e valide esta versão separadamente. A referência é MySQL 8.4."];
    }

    /** As mensagens exibidas são fixas. Não retornar mensagens de exceções do servidor. */
    public static function executar(#[\SensitiveParameter] array $config): array
    {
        $itens = [];
        $marcador = null;
        $etapa = 'Conexão';
        $dica = 'Confira o servidor, a porta e as credenciais da base de teste no arquivo privado.';
        $registrar = static function (string $nome, bool $ok, string $texto) use (&$itens): void {
            $itens[] = ['nome' => $nome, 'ok' => $ok, 'texto' => $texto];
        };
        $segura = in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['on', '1'], true) && isset($_COOKIE[session_name()]);
        $registrar('HTTPS e sessão', $segura, $segura
            ? 'O navegador devolveu o cookie de sessão em uma segunda requisição segura.'
            : 'Confira o HTTPS e o cookie de sessão.');
        $registrar('PHP', PHP_VERSION_ID >= 80300 && PHP_INT_SIZE >= 8,
            PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . ' · ' . (PHP_INT_SIZE * 8) . ' bits. Alvo mínimo do projeto: 8.3 em 64 bits.');
        $driver = extension_loaded('pdo_mysql') && class_exists(PDO::class) && in_array('mysql', PDO::getAvailableDrivers(), true);
        $registrar('PDO MySQL', $driver, $driver ? 'Driver disponível no PHP web.' : 'Solicite a extensão pdo_mysql para a versão web do PHP.');
        $extras = [];
        foreach (['openssl', 'fileinfo', 'mbstring'] as $ext) {
            if (!extension_loaded($ext)) { $extras[] = $ext; }
        }
        if (!extension_loaded('gd') && !extension_loaded('imagick')) { $extras[] = 'GD ou Imagick'; }
        if ($driver) {
            try {
                $pdo = Conexao::abrir($config);
                $registrar('Conexão', true, 'Acesso à base selecionada com a conta de teste.');
                $etapa = 'Banco';
                $dica = 'Confirme o produto e a versão no phpMyAdmin.';
                $info = $pdo->query('SELECT VERSION() AS versao, @@version_comment AS edicao')->fetch();
                $banco = self::verificarBanco($info['versao'], $info['edicao']);
                $registrar('Banco', $banco['ok'], $banco['texto']);
                $etapa = 'Tabela de teste';
                $dica = 'Confira a base selecionada e a importação de 01_instalar.sql. A tabela precisa usar InnoDB.';
                $tabela = $pdo->prepare('SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
                $tabela->execute(['agb_e01_verificacao']);
                if (strtolower((string)$tabela->fetchColumn()) !== 'innodb') { throw new RuntimeException('engine'); }
                $registrar($etapa, true, 'Tabela exclusiva da homologação em InnoDB.');
                $etapa = 'Leitura do marcador';
                $dica = 'Confira o registro marcador na tabela de teste pelo phpMyAdmin.';
                $ler = $pdo->prepare('SELECT valor FROM agb_e01_verificacao WHERE chave = ?');
                $ler->execute(['marcador']);
                $valor = $ler->fetchColumn();
                if (!in_array($valor, ['FEIRA-01','FEIRA-02'], true)) { throw new RuntimeException('marker'); }
                $marcador = $valor;
                $registrar($etapa, true, 'Consulta preparada sem valor de reserva na tela.');
                $etapa = 'Gravação e reversão';
                $dica = 'Confira permissão de INSERT e SELECT, transações e codificação utf8mb4 no banco de teste.';
                $id = 'ensaio-' . bin2hex(random_bytes(12));
                $texto = 'Açaí · São Sebastião 🥚';
                try {
                    $pdo->beginTransaction();
                    $gravar = $pdo->prepare('INSERT INTO agb_e01_verificacao (chave, valor) VALUES (?, ?)');
                    $gravar->execute([$id, $texto]);
                    $ler->execute([$id]);
                    if ($ler->fetchColumn() !== $texto) { throw new RuntimeException('utf8mb4'); }
                } finally {
                    if ($pdo->inTransaction()) { $pdo->rollBack(); }
                }
                $ler->execute([$id]);
                if ($ler->fetchColumn() !== false) { throw new RuntimeException('rollback'); }
                $registrar($etapa, true, 'Texto utf8mb4 gravado e lido. A linha temporária desapareceu após ROLLBACK.');
            } catch (Throwable) {
                $registrar($etapa, false, $dica);
            }
        }
        return ['versao' => 'E01.1', 'marcador' => $marcador, 'itens' => $itens, 'extras' => $extras,
                'ok' => count($itens) === 8 && !in_array(false, array_column($itens, 'ok'), true)];
    }
}
