<?php
declare(strict_types=1);

namespace Agrobanc\Auditoria;

final class Registro
{
    // Apenas metadados internos. Nunca registrar corpo, cabeçalhos, sessão ou exceção.
    public static function requisicao(string $id, int $status, string $codigo): void
    {
        error_log(json_encode([
            'servico' => 'E01', 'utc' => gmdate('Y-m-d\TH:i:s\Z'),
            'requisicaoId' => $id, 'http' => $status, 'codigo' => $codigo,
        ], JSON_THROW_ON_ERROR));
    }
}
