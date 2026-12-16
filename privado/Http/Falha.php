<?php
declare(strict_types=1);

namespace Agrobanc\Http;

final class Falha extends \RuntimeException
{
    public function __construct(
        public readonly int $status,
        public readonly string $codigo,
        string $mensagem,
        public readonly array $dadosPublicos = [],
    ) {
        parent::__construct($mensagem);
    }
}
