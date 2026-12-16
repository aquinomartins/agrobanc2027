<?php
declare(strict_types=1);

namespace Agrobanc\Atendimento;

use Agrobanc\Feira\Catalogo;
use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\{Exato, Motor, Politica, Tipo};
use DateTimeImmutable;
use PDO;

final readonly class Cotacao
{
    public function __construct(private PDO $db) {}

    public static function termos(array $cotacao): array
    {
        unset($cotacao['validade'], $cotacao['decisao']);
        return $cotacao;
    }

    public function calcular(string $id, array $entrada, string $ator, bool $travar = false): array
    {
        $modalidade = $entrada['modalidade'] ?? 'retirada';
        $revisao = $entrada['revisao'] ?? 0;
        if (!in_array($modalidade, ['retirada','entrega'], true) || !is_int($revisao) || $revisao < 1) {
            throw new Falha(422, 'campos', '');
        }
        $linha = (new Catalogo($this->db))->atuais([$id], $travar, exigirSaldo: false)[$id] ?? null;
        if (!$linha) {
            throw new Falha(404, 'ofertaIndisponivel', '');
        }
        if ($linha['revisao'] !== $revisao) {
            throw new Falha(409, 'alterado', '');
        }
        $pacotes = $entrada['pacotes'] ?? $linha['minimo'];
        if (!is_int($pacotes) || $pacotes < $linha['minimo'] || $pacotes > 1000000) {
            throw new Falha(422, 'quantidadeCotacao', '');
        }
        $entrega = $linha['modalidade'] === 'entrega_a_combinar';
        if ($modalidade === 'entrega' && !$entrega) {
            throw new Falha(422, 'semEntrega', '');
        }
        if ($pacotes > $linha['saldo']) {
            throw new Falha(409, 'saldoCotacao', '');
        }
        $quantidade = Exato::produto($linha['conteudo'], $pacotes);
        $encargos = $modalidade === 'entrega' ? null : 0;
        $fatos = Catalogo::fatos($linha, $quantidade);
        $fatos['encargos'] = $encargos;
        $fatos += ['lote' => $linha['lote'], 'limite' => $linha['limite'], 'ate' => $linha['ate'], 'ponto' => $linha['ponto'],
            'modalidade' => $modalidade];
        $recurso = "oferta:$id";
        $agora = new DateTimeImmutable();
        if ($agora->getTimestamp() >= $linha['limite']) {
            throw new Falha(409, 'alterado', '');
        }
        $motor = new Motor([new Politica($recurso, 0, 253402300799, 0, 0)]);
        $preco = $motor->pedir(Tipo::Preco, $ator, $recurso, $revisao, $agora, $fatos);
        $validade = min($linha['limite'], $preco->validade->getTimestamp());
        return compact('modalidade','entrega','quantidade','pacotes','encargos','validade') + [
            'decisao' => $preco->id, 'compraDireta' => (bool)$linha['compra_direta'], 'total' => $preco->valores['total'],
            'subtotal' => Exato::produto($linha['preco'], $pacotes),
        ] + array_intersect_key($linha, array_flip(['id','revisao','banca','vendedor','nome','produto','lote',
            'minimo','unidade','conteudo','preco','retirada','ate','ponto','limite','variedade','embalagem','acucar']));
    }
}
