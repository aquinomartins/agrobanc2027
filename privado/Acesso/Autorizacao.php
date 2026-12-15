<?php
declare(strict_types=1);

namespace Agrobanc\Acesso;

use Agrobanc\Http\Falha;

// As concessões vêm da sessão validada ou de um vínculo relido pelo servidor.
final readonly class Autorizacao
{
    public function __construct(private string $ator, private array $concessoes) {}

    public function exigir(string $ator, string $acao, string $recurso): void
    {
        if ($ator === '' || $ator !== $this->ator || $recurso === '' || $acao === ''
            || !in_array($acao, $this->concessoes[$recurso] ?? [], true)) {
            throw new Falha(403, 'acesso', 'Ação não autorizada para este recurso.');
        }
    }
}
