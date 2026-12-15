<?php
declare(strict_types=1);

namespace Agrobanc\Dominio;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final readonly class Medidas
{
    public function __construct(public int $centavos, public int $quantidade, public string $unidade)
    {
        if ($centavos < 1 || $quantidade < 1 || !in_array($unidade, ['g', 'ml', 'un'], true)) {
            throw new InvalidArgumentException('Informe preço e conteúdo positivos com unidade de base.');
        }
    }

    public function reais(): string
    {
        $inteiro = (string)intdiv($this->centavos, 100);
        return 'R$ ' . preg_replace('/\B(?=(\d{3})+$)/', '.', $inteiro) . sprintf(',%02d', $this->centavos % 100);
    }

    public static function local(DateTimeImmutable $instante): string
    {
        return $instante->setTimezone(new DateTimeZone('America/Sao_Paulo'))->format('d/m/Y H:i:s');
    }
}
