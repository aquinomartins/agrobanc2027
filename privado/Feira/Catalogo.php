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
               HEX(z.id) AS regiao_id, z.nome AS regiao, t.variedade, t.embalagem, t.acucar, t.ponto, t.modalidade,
               UNIX_TIMESTAMP(t.ate) AS ate, CAST(UNIX_TIMESTAMP(r.fim_utc) AS UNSIGNED) AS limite,
               UNIX_TIMESTAMP(u.retirada_utc) AS retirada, s.saldo, u.minimo, u.recado, HEX(t.capa) AS capa, HEX(t.foto) AS segunda
        FROM agb_publicacao u
        JOIN agb_oferta_revisao r ON r.oferta_id=u.oferta_id AND r.revisao=u.revisao
        JOIN agb_oferta o ON o.id=r.oferta_id
        JOIN agb_lote l ON l.id=o.lote_id AND l.banca_id=o.banca_id
        JOIN agb_produto p ON p.id=l.produto_id
        JOIN agb_banca b ON b.id=o.banca_id
        JOIN agb_banca_perfil bp ON bp.banca=b.id
        JOIN agb_regiao z ON z.id=bp.regiao
        JOIN agb_oferta_termos t ON t.oferta=o.id AND t.revisao=u.revisao AND t.banca=b.id
        JOIN agb_estoque s ON s.lote=l.id
        WHERE bp.estado='habilitada' AND z.ativa=1 AND t.capa IS NOT NULL
          AND u.liberada=1 AND s.saldo>=u.minimo AND u.retirada_utc>UTC_TIMESTAMP(6)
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
            SELECT DISTINCT produto, regiao_id, nome FROM aptas ORDER BY nome, produto, regiao_id LIMIT 7 OFFSET ?
            ) SELECT a.* FROM aptas a JOIN pagina g USING(produto,regiao_id) ORDER BY a.nome, a.produto, a.regiao_id, a.id LIMIT 1001";
        $q = $this->db->prepare($consulta);
        $q->bindValue(1, '%' . strtr($busca, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
        $q->bindValue(2, $dia, PDO::PARAM_INT);
        $q->bindValue(3, $dia, PDO::PARAM_INT);
        $q->bindValue(4, 6 * ($pagina - 1), PDO::PARAM_INT);
        $q->execute();
        $grupos = [];
        $total = 0;
        while ($o = $q->fetch(PDO::FETCH_ASSOC)) {
            if (++$total > 1000) {
                throw new \OverflowException('Conjunto excedeu o limite de comparação.');
            }
            $grupos[$o['produto'] . $o['regiao_id']][$o['id']] = $o;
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
    public function loja(string $id): ?array
    {
        $q = $this->db->prepare("SELECT b.nome, z.nome AS regiao, p.retirada, HEX(p.avatar) AS avatar
            FROM agb_banca b JOIN agb_banca_perfil p ON p.banca=b.id JOIN agb_regiao z ON z.id=p.regiao
            WHERE b.id=UNHEX(?) AND p.estado='habilitada' AND z.ativa=1");
        $q->execute([$id]);
        $loja = $q->fetch(PDO::FETCH_ASSOC);
        if (!$loja) {
            return null;
        }
        $ofertas = $this->db->prepare(self::CONSULTA . ' AND b.id=UNHEX(?) ORDER BY p.nome, o.id LIMIT 51');
        $ofertas->execute([$id]);
        return $loja + ['ofertas' => $ofertas->fetchAll(PDO::FETCH_ASSOC)];
    }

    public function foto(string $id, string $uso): ?string
    {
        if ($uso === 'avatar') {
            $q = $this->db->prepare("SELECT i.bytes FROM agb_banca_perfil p
                JOIN agb_imagem i ON i.banca=p.banca AND i.id=p.avatar JOIN agb_regiao z ON z.id=p.regiao
                WHERE p.banca=UNHEX(?) AND p.estado='habilitada' AND z.ativa=1");
        } else {
            $campo = $uso === 'capa' ? 'capa' : 'segunda';
            $q = $this->db->prepare('SELECT i.bytes FROM (' . self::CONSULTA . ' AND o.id=UNHEX(?)) o
                JOIN agb_imagem i ON i.id=UNHEX(o.' . $campo . ') AND i.banca=UNHEX(o.banca)');
        }
        $q->execute([$id]);
        $bytes = $q->fetchColumn();
        return is_string($bytes) ? $bytes : null;
    }
}
