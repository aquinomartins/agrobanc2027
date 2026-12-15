<?php
declare(strict_types=1);

namespace Agrobanc\Http;

final class Entrada
{
    public static function validar(string $dominio): array
    {
        if (!hash_equals($dominio, strtolower($_SERVER['HTTP_HOST'] ?? ''))
            || !hash_equals('https://' . $dominio, strtolower($_SERVER['HTTP_ORIGIN'] ?? ''))) {
            throw new Falha(403, 'origem', 'Use exatamente o endereço de teste autorizado.');
        }
        if (($_SERVER['HTTP_X_AGROBANC'] ?? '') !== 'E01'
            || !preg_match('~^application/json(?:\s*;\s*charset=utf-8)?$~iD', $_SERVER['CONTENT_TYPE'] ?? '')
            || (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 1024) {
            throw new Falha(400, 'contrato', 'Confira a versão dos arquivos de teste.');
        }
        $texto = file_get_contents('php://input', false, null, 0, 1025);
        $dados = json_decode($texto, true, 4);
        $acao = $dados['acao'] ?? null;
        if (strlen($texto) > 1024 || !in_array($acao, ['preparar', 'entrar', 'testar', 'sair'], true)
            || count($dados) !== ($acao === 'entrar' ? 2 : 1)) {
            throw new Falha(400, 'contrato', 'Ação de teste ou campos inválidos.');
        }
        if ($acao === 'entrar' && (!is_string($dados['chave'] ?? null)
            || !preg_match('/\A[0-9a-f]{48}\z/', $dados['chave']))) {
            throw new Falha(422, 'formato', 'Use a chave de 48 caracteres gerada no computador.');
        }
        return $dados;
    }
}
