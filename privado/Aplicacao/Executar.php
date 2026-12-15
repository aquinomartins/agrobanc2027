<?php
declare(strict_types=1);

namespace Agrobanc\Aplicacao;

use Agrobanc\Acesso\Autorizacao;
use Agrobanc\Nucleo\{Avaliador, Contexto, Decisao, Estoque, Pedidos, Tipo};
use DateTimeImmutable;
use DomainException;

// Fronteira interna. Nenhum adaptador de escrita comercial é instalado na E01.
final readonly class Executar
{
    public function __construct(private Avaliador $nucleo, private Estoque $estoque, private Pedidos $pedidos) {}

    public function aplicar(Autorizacao $acesso, Contexto $c, array $fatos): Decisao
    {
        $acesso->exigir($c->ator, $c->acao, $c->recurso);
        if ($c->simulacao || $c->hashFatos !== hash('sha256', json_encode($fatos, JSON_THROW_ON_ERROR))) {
            throw new DomainException('Simulação ou fatos divergentes.');
        }
        $d = $this->nucleo->avaliar($c, $fatos);
        $agora = new DateTimeImmutable();
        if (!$d->permitida || $d->contexto !== $c || $d->id === '' || $d->versaoAvaliador === ''
            || $d->motivo === '' || $c->instante > $agora || $d->validade <= $agora) {
            throw new DomainException('Decisão inaplicável.');
        }
        match ([$c->tipo, $c->acao]) {
            [Tipo::Catalogo, 'Ajustar saldo'] => $this->estoque->movimentar($d),
            [Tipo::Aceite, 'Confirmar pedido'] => $this->pedidos->gravarAcordo($d),
            default => throw new DomainException('Efeito não habilitado.'),
        };
        return $d;
    }
}
