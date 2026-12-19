<?php
declare(strict_types=1);

namespace Agrobanc\Feira;

use PDO;

final readonly class Catalogo
{
    // A publicação fixa a revisão autorizada. Nenhuma versão futura, vencida ou sem saldo entra na feira.
    private const CONSULTA = <<<'SQL'
        SELECT HEX(o.id) AS id, HEX(b.id) AS banca, HEX(p.id) AS produto, b.nome AS vendedor,
               COALESCE(oc.nome,p.nome) AS nome, p.unidade, HEX(l.id) AS lote, r.inicio_utc AS publicada, l.conteudo, r.preco_centavos AS preco, u.revisao,
               HEX(z.id) AS regiao_id, z.nome AS regiao, HEX(cat.id) AS categoria_id, cat.nome AS categoria, t.variedade, t.embalagem, t.acucar, t.ponto, t.modalidade,
               LOWER(TRIM(REGEXP_REPLACE(t.variedade, '[[:space:]]+', ' '))) COLLATE utf8mb4_bin AS variedade_grupo,
               COALESCE(CONCAT('c:',HEX(cat.id)), CONCAT('p:',HEX(p.id),':',
                   LOWER(TRIM(REGEXP_REPLACE(t.variedade, '[[:space:]]+', ' '))))) COLLATE utf8mb4_bin AS grupo_comparacao,
               UNIX_TIMESTAMP(t.ate) AS ate, CAST(UNIX_TIMESTAMP(r.fim_utc) AS UNSIGNED) AS limite,
               UNIX_TIMESTAMP(u.retirada_utc) AS retirada, (s.saldo-s.comprometido) AS saldo, (vd.oferta IS NOT NULL) AS compra_direta,
               u.minimo, u.recado, HEX(t.capa) AS capa, HEX(t.foto) AS segunda
        FROM agb_publicacao u
        JOIN agb_oferta_revisao r ON r.oferta_id=u.oferta_id AND r.revisao=u.revisao
        JOIN agb_oferta o ON o.id=r.oferta_id
        JOIN agb_lote l ON l.id=o.lote_id AND l.banca_id=o.banca_id
        JOIN agb_produto p ON p.id=l.produto_id
        JOIN agb_banca b ON b.id=o.banca_id
        LEFT JOIN agb_produto_referencia pr ON pr.produto=p.id
        LEFT JOIN agb_classificacao_banca cb ON cb.produto=p.id AND cb.banca=b.id
        LEFT JOIN agb_oferta_catalogo oc ON oc.oferta=o.id AND oc.revisao=u.revisao
        LEFT JOIN agb_categoria cat ON cat.id=COALESCE(oc.categoria,cb.categoria,pr.categoria)
        JOIN agb_banca_perfil bp ON bp.banca=b.id
        JOIN agb_regiao z ON z.id=bp.regiao
        JOIN agb_oferta_termos t ON t.oferta=o.id AND t.revisao=u.revisao AND t.banca=b.id
        JOIN agb_estoque s ON s.lote=l.id
        LEFT JOIN agb_venda_direta vd ON vd.oferta=t.oferta AND vd.revisao=t.revisao
        WHERE bp.estado='habilitada' AND z.ativa=1 AND t.capa IS NOT NULL
          AND u.liberada=1 AND NOT EXISTS (SELECT 1 FROM agb_oferta_arquivada ar WHERE ar.oferta=o.id)
          AND u.retirada_utc>UTC_TIMESTAMP(6)
          AND NOT EXISTS (SELECT 1 FROM agb_ocorrencia_estoque e WHERE e.lote=l.id AND e.ativa=1)
          AND r.inicio_utc<=UTC_TIMESTAMP(6) AND r.fim_utc>UTC_TIMESTAMP(6)
        SQL;
    private const DISPONIVEL = ' AND s.saldo-s.comprometido>=u.minimo';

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
        $q = $this->db->prepare(self::CONSULTA . self::DISPONIVEL . ' AND o.id=UNHEX(?) FOR UPDATE');
        $q->execute([$id]);
        return $q->fetch(PDO::FETCH_ASSOC) ?: throw new \DomainException('Oferta indisponível.');
    }

    public function regioes(): array
    {
        return $this->db->query('SELECT HEX(id) AS id, nome FROM agb_regiao WHERE ativa=1 ORDER BY nome, id LIMIT 100')->fetchAll();
    }

    public function bancasDisponiveis(): array
    {
        $sql = self::CONSULTA . self::DISPONIVEL;
        return $this->db->query("SELECT DISTINCT banca FROM ($sql) disponiveis LIMIT 2001")->fetchAll(PDO::FETCH_COLUMN);
    }

    public function semelhantes(string $oferta): array
    {
        $base = self::CONSULTA . self::DISPONIVEL;
        $q = $this->db->prepare("WITH ofertas AS ($base), escolhida AS (SELECT * FROM ofertas WHERE id=?)
            SELECT a.* FROM ofertas a JOIN escolhida e USING(grupo_comparacao,regiao_id,unidade)
            ORDER BY (a.id=e.id) DESC,a.preco,a.id LIMIT 1000");
        $q->execute([$oferta]);
        return $q->fetchAll(PDO::FETCH_ASSOC);
    }

    public function contarBusca(array $filtros, string $dia): void
    {
        if ($filtros['q'] === '' || $filtros['regiao'] === '' || $filtros['pagina'] !== 1
            || $filtros['busca']['quantidade'] !== '' || $filtros['categoria'] !== '' || $filtros['variedade'] !== '' || $filtros['dia']
            || $filtros['semAcucar'] || $filtros['precoMax'] || $filtros['modalidade'] !== 'retirada') {
            return;
        }
        $q = $this->db->prepare('SELECT HEX(p.id) FROM agb_produto p JOIN agb_regiao r ON r.id=UNHEX(?) AND r.ativa=1
            WHERE p.nome=? AND (?=\'\' OR p.unidade=?) LIMIT 2');
        $q->execute([$filtros['regiao'],$filtros['q'],$filtros['unidade'],$filtros['unidade']]);
        $produtos = $q->fetchAll(PDO::FETCH_COLUMN);
        if (count($produtos) !== 1) {
            return;
        }
        $sql = self::CONSULTA . ' AND p.id=UNHEX(?) AND z.id=UNHEX(?)';
        $q = $this->db->prepare("SELECT COUNT(*) AS publicadas,COUNT(CASE WHEN saldo>=minimo THEN 1 END) AS disponiveis
            FROM ($sql) ofertas");
        $q->execute([$produtos[0],$filtros['regiao']]);
        $v = $q->fetch(PDO::FETCH_ASSOC);
        $zero = (int)$v['disponiveis'] === 0;
        $uma = (int)$v['disponiveis'] === 1;
        $varias = $v['disponiveis'] > 1;
        $semEstoque = $zero && $v['publicadas'] > 0;
        $q = $this->db->prepare('INSERT INTO agb_busca_abastecimento (dia,regiao,produto,zero,uma,varias,sem_estoque)
            VALUES (?,UNHEX(?),UNHEX(?),?,?,?,?) AS nova ON DUPLICATE KEY UPDATE
            zero=agb_busca_abastecimento.zero+nova.zero,uma=agb_busca_abastecimento.uma+nova.uma,
            varias=agb_busca_abastecimento.varias+nova.varias,sem_estoque=agb_busca_abastecimento.sem_estoque+nova.sem_estoque');
        $q->execute([$dia,$filtros['regiao'],$produtos[0],(int)$zero,(int)$uma,(int)$varias,(int)$semEstoque]);
    }

    public function categorias(): array
    {
        $sql = self::CONSULTA . self::DISPONIVEL . ' AND cat.id IS NOT NULL';
        return $this->db->query("SELECT DISTINCT categoria_id AS id,categoria AS nome FROM ($sql) disponiveis
            ORDER BY nome,id LIMIT 30")->fetchAll(PDO::FETCH_ASSOC);
    }

    public function grupos(array $filtros): array
    {
        // Paginação por família, antes de calcular os pares. SQL limita o recorte e D03 decide dentro dele.
        $sql = self::CONSULTA . " AND COALESCE(oc.nome,p.nome) LIKE ? ESCAPE '!' AND (?='' OR z.id=UNHEX(?)) AND (?='' OR cat.id=UNHEX(?))";
        $consulta = "WITH aptas AS ($sql), paginas AS (
            SELECT grupo_comparacao, regiao_id, unidade, MAX(publicada) AS ultima FROM aptas
            GROUP BY grupo_comparacao, regiao_id, unidade
            ORDER BY ultima DESC, grupo_comparacao, regiao_id, unidade LIMIT 7 OFFSET ?
            ) SELECT a.* FROM aptas a JOIN paginas g USING(grupo_comparacao,regiao_id,unidade)
            ORDER BY g.ultima DESC, g.grupo_comparacao, g.regiao_id, g.unidade, a.id LIMIT 1001";
        $q = $this->db->prepare($consulta);
        $q->bindValue(1, '%' . strtr($filtros['q'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%');
        $q->bindValue(2, $filtros['regiao']);
        $q->bindValue(3, $filtros['regiao']);
        $q->bindValue(4, $filtros['categoria'] ?? '');
        $q->bindValue(5, $filtros['categoria'] ?? '');
        $q->bindValue(6, 6 * ($filtros['pagina'] - 1), PDO::PARAM_INT);
        $q->execute();
        $grupos = [];
        $total = 0;
        while ($o = $q->fetch(PDO::FETCH_ASSOC)) {
            if (++$total > 1000) {
                throw new \OverflowException('Recorte de comparação amplo.');
            }
            $grupos[$o['regiao_id'] . ':' . $o['unidade'] . ':' . $o['grupo_comparacao']][] = $o;
        }
        return $grupos;
    }

    public function paraAlerta(string $produto, string $regiao, ?int $teto): ?array
    {
        $consulta = self::CONSULTA . self::DISPONIVEL . ' AND p.id=UNHEX(?) AND z.id=UNHEX(?)';
        $parametros = [$produto,$regiao];
        if ($teto !== null) {
            $consulta .= ' AND r.preco_centavos<=?';
            $parametros[] = $teto;
        }
        $q = $this->db->prepare($consulta . ' ORDER BY r.preco_centavos,o.id LIMIT 1');
        $q->execute($parametros);
        return $q->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function atuais(array $ids, bool $travar = false, bool $exigirSaldo = true): array
    {
        $parametros = implode(',', array_fill(0, count($ids), 'UNHEX(?)'));
        $q = $this->db->prepare(self::CONSULTA . ($exigirSaldo ? self::DISPONIVEL : '') . " AND o.id IN ($parametros)" . ($travar ? ' FOR SHARE' : ''));
        $q->execute($ids);
        return array_column($q->fetchAll(), null, 'id');
    }

    public function loja(string $id, string $selecionada = ''): ?array
    {
        $q = $this->db->prepare("SELECT b.nome, z.nome AS regiao, p.retirada, HEX(p.avatar) AS avatar
            FROM agb_banca b JOIN agb_banca_perfil p ON p.banca=b.id JOIN agb_regiao z ON z.id=p.regiao
            WHERE b.id=UNHEX(?) AND p.estado='habilitada' AND z.ativa=1");
        $q->execute([$id]);
        $loja = $q->fetch(PDO::FETCH_ASSOC);
        if (!$loja) {
            return null;
        }
        $ofertas = $this->db->prepare(self::CONSULTA . self::DISPONIVEL . ' AND b.id=UNHEX(?) ORDER BY (o.id=UNHEX(?)) DESC,nome,o.id LIMIT 51');
        $ofertas->execute([$id,$selecionada]);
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
            $q = $this->db->prepare('SELECT i.bytes FROM (' . self::CONSULTA . self::DISPONIVEL . ' AND o.id=UNHEX(?)) o
                JOIN agb_imagem i ON i.id=UNHEX(o.' . $campo . ') AND i.banca=UNHEX(o.banca)');
        }
        $q->execute([$id]);
        $bytes = $q->fetchColumn();
        return is_string($bytes) ? $bytes : null;
    }
}
