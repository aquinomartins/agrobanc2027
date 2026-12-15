<?php
declare(strict_types=1);

namespace Agrobanc\Catalogo;

use Agrobanc\Http\Falha;

final class Imagem
{
    public const MAX = 4000000;
    public const TIPOS = [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP];

    public static function derivar(string $dados): array
    {
        if (!function_exists('imagewebp') || !(gd_info()['WebP Support'] ?? false)) {
            throw new Falha(503, 'imagemIndisponivel', 'Ative GD com WebP.');
        }
        $bytes = base64_decode($dados, true);
        $info = $bytes !== false && strlen($bytes) <= self::MAX ? @getimagesizefromstring($bytes) : false;
        if (!$info || !in_array($info[2], self::TIPOS, true)
            || $info[0] < 1 || $info[1] < 1 || $info[0] > 5000 || $info[1] > 5000
            || $info[0] * $info[1] > 12000000) {
            throw new Falha(422, 'imagem', 'Confira o tipo, tamanho e dimensões.');
        }
        $origem = @imagecreatefromstring($bytes);
        if (!$origem) {
            throw new Falha(422, 'imagem', 'Imagem inválida.');
        }
        $fator = min(1, 1280 / max($info[0], $info[1]));
        $largura = max(1, (int) round($info[0] * $fator));
        $altura = max(1, (int) round($info[1] * $fator));
        $nova = imagecreatetruecolor($largura, $altura);
        imagealphablending($nova, false);
        imagesavealpha($nova, true);
        imagecopyresampled($nova, $origem, 0, 0, 0, 0, $largura, $altura, $info[0], $info[1]);
        ob_start();
        try {
            $ok = imagewebp($nova, null, 82);
            $derivado = ob_get_contents();
        } finally {
            ob_end_clean();
        }
        if (!$ok || !is_string($derivado) || strlen($derivado) > 1000000
            || (@getimagesizefromstring($derivado)[2] ?? null) !== IMAGETYPE_WEBP) {
            throw new Falha(422, 'imagem', 'Não foi possível preparar a foto.');
        }
        return ['bytes' => $derivado, 'largura' => $largura, 'altura' => $altura];
    }
}
