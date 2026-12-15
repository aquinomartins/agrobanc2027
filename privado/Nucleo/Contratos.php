<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

use DateTimeImmutable;
use InvalidArgumentException;

enum Tipo: string
{
    case Acesso = 'D01';
    case Catalogo = 'D02';
    case Elegibilidade = 'D03';
    case Preco = 'D04';
    case Ordenacao = 'D05';
    case Troca = 'D06';
    case Interacao = 'D07';
    case Incentivo = 'D08';
    case Aceite = 'D09';
    case Conciliacao = 'D10';
    case Resultado = 'D11';
    case Intervencao = 'D12';
    case Politica = 'D13';
    case Coletiva = 'D14';
}

final readonly class Contexto
{
    // Criado no servidor após leitura dos fatos. Revisão e resumo vinculam o conteúdo.
    public function __construct(
        public Tipo $tipo,
        public string $ator,
        public string $acao,
        public string $recurso,
        public int $revisao,
        public string $politica,
        public DateTimeImmutable $instante,
        public string $hashFatos,
        public bool $simulacao = false,
        public ?string $semente = null,
    ) {
        if ($revisao < 1 || $politica === '' || !preg_match('/^[a-f0-9]{64}$/D', $hashFatos)) {
            throw new InvalidArgumentException('Contexto sem versão ou resumo íntegro.');
        }
    }
}

final readonly class Decisao
{
    public function __construct(
        public Contexto $contexto,
        public string $id,
        public string $versaoAvaliador,
        public bool $permitida,
        public string $motivo,
        public DateTimeImmutable $validade,
        public array $valores = [],
    ) {}
}

interface Avaliador
{
    public function avaliar(Contexto $contexto, array $fatos): Decisao;
}

interface Estoque
{
    public function movimentar(Decisao $decisao): void;
}

interface Pedidos
{
    public function gravarAcordo(Decisao $decisao): void;
}
