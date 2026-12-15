<?php
declare(strict_types=1);

namespace Agrobanc\Acesso;

use Agrobanc\Http\Falha;

final class Sessao
{
    private const COOKIE = ['path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict'];

    public static function abrir(): void
    {
        if (!extension_loaded('session') || session_status() !== PHP_SESSION_NONE) {
            throw new Falha(503, 'sessao_php', 'Confira a extensão de sessões e desative o início automático.');
        }
        session_name('__Host-AgrobancE01');
        session_cache_limiter('');
        session_set_cookie_params(self::COOKIE + ['domain' => '', 'lifetime' => 0]);
        if (!session_start(['use_strict_mode' => 1, 'use_only_cookies' => 1, 'use_cookies' => 1])) {
            throw new Falha(503, 'sessao_php', 'Confira a pasta de sessões do PHP.');
        }
    }

    public static function preparar(): array
    {
        $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
        return ['csrf' => $_SESSION['csrf']];
    }

    public static function validarCsrf(): void
    {
        if (!isset($_SESSION['csrf'])) {
            throw new Falha(401, 'sessao', 'Sessão ausente. Confira os cookies e entre novamente.');
        }
        if (!hash_equals($_SESSION['csrf'], $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
            throw new Falha(403, 'csrf', 'Atualize a página e entre novamente.');
        }
    }

    public static function entrar(#[\SensitiveParameter] string $chave, #[\SensitiveParameter] array $c): array
    {
        $agora = time();
        if (($_SESSION['espera'] ?? 0) > $agora) {
            header('Retry-After: 60');
            throw new Falha(429, 'tentativas', 'Aguarde um minuto antes de tentar novamente.');
        }
        if (!hash_equals($c['chave'], $chave)) {
            $_SESSION['falhas'] = ($_SESSION['falhas'] ?? 0) + 1;
            if ($_SESSION['falhas'] >= 5) {
                $_SESSION['espera'] = $agora + 60;
                $_SESSION['falhas'] = 0;
            }
            throw new Falha(403, 'chave', 'A chave de teste não confere.');
        }
        if (!session_regenerate_id(true)) {
            throw new Falha(503, 'sessao_php', 'Não foi possível renovar a sessão.');
        }
        $_SESSION = [
            'ate' => $agora + 600, 'ultima' => $agora, 'selo' => self::selo($c),
            'concessoes' => ['sonda' => ['testar', 'sair']],
        ];
        return ['iniciada' => true] + self::preparar();
    }

    private static function selo(#[\SensitiveParameter] array $c): string
    {
        return hash_hmac('sha256', implode('|', [$c['ambiente'], $c['dominio'], $c['banco'] ?? '']), $c['chave']);
    }

    public static function autorizar(#[\SensitiveParameter] array $c, string $acao): void
    {
        if (($_SESSION['ate'] ?? 0) <= time() || ($_SESSION['ultima'] ?? 0) + 300 <= time()
            || !hash_equals(self::selo($c), $_SESSION['selo'] ?? '')) {
            self::sair();
            throw new Falha(401, 'sessao', 'Sessão ausente ou expirada. Entre novamente.');
        }
        (new Autorizacao('operador_teste', $_SESSION['concessoes'] ?? []))->exigir('operador_teste', $acao, 'sonda');
        $_SESSION['ultima'] = time();
    }

    public static function sair(): array
    {
        $_SESSION = [];
        if (!session_destroy()) {
            throw new Falha(503, 'sessao_php', 'Não foi possível encerrar a sessão. Feche o navegador.');
        }
        setcookie(session_name(), '', self::COOKIE + ['expires' => 1]);
        return ['saiu' => true];
    }
}
