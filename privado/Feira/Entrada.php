<?php
declare(strict_types=1);

namespace Agrobanc\Feira;

use Agrobanc\Http\Falha;

final class Entrada
{
    public const COOKIE = '__Host-agrobanc-feira';

    public static function sessao(bool $criar): string
    {
        $id = $_COOKIE[self::COOKIE] ?? '';
        if (is_string($id) && preg_match('/^[a-f0-9]{32}$/D', $id)) {
            return $id;
        }
        if (!$criar) {
            throw new Falha(404, 'ausente', 'Comparação indisponível.');
        }
        $id = bin2hex(random_bytes(16));
        setcookie(self::COOKIE, $id, ['path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
        return $id;
    }

    public static function id(mixed $valor): string
    {
        if (!is_string($valor) || !preg_match('/^[a-f0-9]{64}$/D', $valor)) {
            throw new Falha(400, 'id', 'Identificador inválido.');
        }
        return $valor;
    }
}
