<?php
declare(strict_types=1);

namespace Agrobanc\Feira;

use Agrobanc\Nucleo\{Motor, Tipo};
use DateTimeImmutable;
use PDO;

final readonly class Catalogo
{
    // A publicação fixa a revisão autorizada. Nenhuma versão futura, vencida ou sem saldo entra na feira.
    private const CONSULTA = <<<'SQL'
        SELECT HEX(o.id) AS id, HEX(b.id) AS banca, HEX(p.id) AS produto, b.nome AS vendedor,
               p.nome, p.unidade, l.conteudo, r.preco_centavos AS preco, u.revisao,
               UNIX_TIMESTAMP(u.retirada_utc) AS retirada, u.saldo, u.minimo, u.recado
        FROM agb_publicacao u
        JOIN agb_oferta_revisao r ON r.oferta_id=u.oferta_id AND r.revisao=u.revisao
        JOIN agb_oferta o ON o.id=r.oferta_id
        JOIN agb_lote l ON l.id=o.lote_id AND l.banca_id=o.banca_id
        JOIN agb_produto p ON p.id=l.produto_id
        JOIN agb_banca b ON b.id=o.banca_id
        WHERE u.liberada=1 AND u.saldo>=u.minimo AND u.retirada_utc>UTC_TIMESTAMP(6)
          AND r.inicio_utc<=UTC_TIMESTAMP(6) AND r.fim_utc>UTC_TIMESTAMP(6)
        SQL;

    public function __construct(private PDO $db) {}

    public static function fatos(array $linha, int $demanda = 1): array
    {
        return array_intersect_key($linha, array_flip(['id', 'banca', 'produto', 'unidade', 'conteudo', 'preco',
            'revisao', 'retirada', 'saldo', 'minimo'])) + ['demanda' => $demanda, 'encargos' => 0];
    }

    public function bloquear(string $id): array
    {
        if (!$this->db->inTransaction()) {
            throw new \LogicException('A leitura requer uma transação.');
        }
        $q = $this->db->prepare(self::CONSULTA . ' AND o.id=UNHEX(?) FOR UPDATE');
        $q->execute([$id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: throw new \DomainException('Oferta indisponível.');
    }

    public function feira(Motor $motor, string $busca, string $modo, int $dia, int $pagina): array
    {
        // Paginar por produto antes de calcular os pares para nunca cortar uma dupla.
        $sql = self::CONSULTA . " AND p.nome LIKE ? ESCAPE '!' AND (?=0 OR DAYOFWEEK(
            DATE_SUB(u.retirada_utc, INTERVAL 3 HOUR))=?)";
        $consulta = "WITH aptas AS ($sql), pagina AS (
            SELECT DISTINCT produto, nome FROM aptas ORDER BY nome, produto LIMIT 7 OFFSET ?
            ) SELECT a.* FROM aptas a JOIN pagina g USING(produto) ORDER BY a.nome, a.produto, a.id LIMIT 1001";
        $q = $this->db->prepare($consulta);
        $q->execute(['%' . strtr($busca, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%', $dia, $dia, 6 * ($pagina - 1)]);
        $grupos = [];
        $total = 0;
        while ($o = $q->fetch(PDO::FETCH_ASSOC)) {
            if (++$total > 1000) {
                throw new \OverflowException('Conjunto excedeu o limite de comparação.');
            }
            $grupos[$o['produto']][$o['id']] = $o;
        }
        $agora = new DateTimeImmutable();
        $pares = [];
        foreach (array_slice($grupos, 0, 6) as $grupo) {
            $ofertas = array_values(array_map(self::fatos(...), $grupo));
            $d = $motor->pedir(Tipo::Ordenacao, 'publico', 'feira', 1, $agora, compact('modo', 'ofertas'));
            if (!$d->permitida) {
                throw new \DomainException('Política indisponível.');
            }
            $v = $d->valores;
            $itens = array_map(static fn($id) => $grupo[$id] + $v['calculos'][$id], $v['ordem']);
            if ($itens) {
                $pares[] = ['itens' => $itens, 'analise' => $v['analise'], 'criterio' => $v['criterio']];
            }
        }
        return ['pares' => $pares, 'mais' => count($grupos) > 6];
    }
}
