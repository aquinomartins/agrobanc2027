<?php
declare(strict_types=1);

namespace Agrobanc\Catalogo;

use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;
use PDO;

require_once __DIR__ . '/Imagem.php';
require_once __DIR__ . '/Ofertas.php';
require_once __DIR__ . '/Publicacao.php';

trait Modulo
{
    use Ofertas, Publicacao;

    private const LOJA = ['bancaSolicitar', 'bancaPerfil', 'bancaPainel', 'foto', 'fotoVer', 'fotoExcluir', 'loteConferir', 'ofertaNova', 'ofertaRevisar',
        'ofertaPublicar', 'ofertaPausar', 'produtoEditar', 'produtoExcluir', 'estoque', 'dadosPublicacao', 'publicarProduto', 'classificarProduto'];
    private const MODERACAO = ['catalogoAdmin', 'regiao', 'regiaoEstado', 'categoria', 'referencia', 'bancaEstado'];

    private function idCatalogo(array $dados, string $chave): string
    {
        $id = $this->campo($dados, $chave);
        $this->exigir(preg_match('/^[a-f0-9]{32}$/iD', $id) === 1, 422, 'campos');
        return strtoupper($id);
    }

    private function inteiroCatalogo(array $dados, string $chave, int $min, int $max): int
    {
        $n = filter_var($dados[$chave] ?? null, FILTER_VALIDATE_INT);
        $this->exigir($n !== false && $n >= $min && $n <= $max, 422, 'campos');
        return $n;
    }

    private function decidirCatalogo(string $operacao, array $fatos = []): void
    {
        $motor = new Motor([new Politica($this->recurso, 0, 253402300799, 0, 0)]);
        $decisao = $motor->pedir(Tipo::Catalogo, $this->pessoa['id'], $this->recurso,
            $this->pessoa['geracao'], new DateTimeImmutable(), $fatos + ['autorizado' => true, 'operacao' => $operacao]);
        $this->exigir($decisao->permitida, 422, 'condicoes');
    }

    private function painelBanca(string $banca): array
    {
        $perfil = $this->sql('SELECT b.nome, p.retirada, p.estado, r.nome AS regiao, HEX(p.avatar) AS avatar
            FROM agb_banca_perfil p JOIN agb_banca b ON p.banca=b.id JOIN agb_regiao r ON r.id=p.regiao
            WHERE p.banca=UNHEX(?)', [$banca])->fetch();
        $ofertas = $this->sql('SELECT HEX(o.id) AS id, HEX(l.id) AS lote, HEX(l.produto_id) AS produto,
            l.conteudo, p.unidade, COALESCE(oc.nome,p.nome) AS nome, HEX(COALESCE(oc.categoria,cb.categoria,pr.categoria)) AS categoria,
            s.saldo, s.comprometido, (vd.oferta IS NOT NULL) AS compraDireta, u.revisao, u.liberada, u.minimo, u.recado, r.preco_centavos AS preco,
            r.fim_utc AS limite, u.retirada_utc AS inicio, t.ate AS fim, t.ponto, t.variedade, t.embalagem, t.acucar,
            t.modalidade, HEX(t.capa) AS capa, HEX(t.foto) AS segunda
            FROM agb_oferta o JOIN agb_lote l ON l.id=o.lote_id JOIN agb_estoque s ON l.id=s.lote
            JOIN agb_produto p ON l.produto_id=p.id JOIN agb_publicacao u ON u.oferta_id=o.id
            JOIN agb_oferta_revisao r ON r.oferta_id=o.id AND r.revisao=u.revisao
            JOIN agb_oferta_termos t ON t.oferta=o.id AND t.revisao=u.revisao
            LEFT JOIN agb_venda_direta vd ON vd.oferta=t.oferta AND vd.revisao=t.revisao
            LEFT JOIN agb_oferta_catalogo oc ON oc.oferta=o.id AND oc.revisao=u.revisao
            LEFT JOIN agb_classificacao_banca cb ON cb.produto=p.id AND cb.banca=o.banca_id
            LEFT JOIN agb_produto_referencia pr ON pr.produto=p.id
            WHERE o.banca_id=UNHEX(?) AND NOT EXISTS (SELECT 1 FROM agb_oferta_arquivada ar WHERE ar.oferta=o.id)
            ORDER BY r.inicio_utc DESC, o.id LIMIT 100', [$banca])->fetchAll();
        $lotes = $this->sql('SELECT HEX(l.id) AS id,HEX(p.id) AS produto,p.nome,p.unidade,l.conteudo,
            HEX(COALESCE(cb.categoria,pr.categoria)) AS categoria, cb.origem AS classificacao, s.saldo, s.comprometido, HEX(e.id) AS ocorrencia, e.contado
            FROM agb_lote l JOIN agb_estoque s ON s.lote=l.id JOIN agb_produto p ON p.id=l.produto_id
            LEFT JOIN agb_ocorrencia_estoque e ON e.lote=l.id AND e.ativa=1
            LEFT JOIN agb_classificacao_banca cb ON cb.banca=l.banca_id AND cb.produto=l.produto_id
            LEFT JOIN agb_produto_referencia pr ON pr.produto=l.produto_id
            WHERE l.banca_id=UNHEX(?) ORDER BY l.id LIMIT 100', [$banca])->fetchAll();
        $movimentos = $this->sql('SELECT HEX(m.lote) AS lote, p.nome, m.tipo, m.quantidade, m.motivo, m.instante
            FROM agb_movimento m JOIN agb_lote l ON l.id=m.lote JOIN agb_produto p ON p.id=l.produto_id
            WHERE l.banca_id=UNHEX(?) ORDER BY m.instante DESC, m.id LIMIT 30', [$banca])->fetchAll();
        $imagens = $this->sql('SELECT HEX(id) AS id FROM agb_imagem WHERE banca=UNHEX(?) ORDER BY criada DESC LIMIT 40',
            [$banca])->fetchAll(PDO::FETCH_COLUMN);
        return compact('perfil', 'ofertas', 'lotes', 'movimentos', 'imagens') + ['produtos'=>$this->referenciasCatalogo($banca),
            'categorias'=>$this->sql('SELECT HEX(id) AS id,nome,unidade FROM agb_categoria ORDER BY nome,id LIMIT 300')->fetchAll()];
    }

    private function referenciasCatalogo(?string $banca = null): array
    {
        return $this->sql('SELECT HEX(p.id) AS id, p.nome, p.unidade, c.nome AS categoria, c.exige_acucar
            FROM agb_produto p JOIN agb_produto_referencia r ON r.produto=p.id
            LEFT JOIN agb_classificacao_banca cb ON cb.produto=p.id AND cb.banca=UNHEX(?)
            JOIN agb_categoria c ON c.id=COALESCE(cb.categoria,r.categoria) ORDER BY p.nome,p.id LIMIT 300',[$banca])->fetchAll();
    }

    private function midiaCatalogo(array $dados, string $campo, string $banca): ?string
    {
        if (!isset($dados[$campo]) || $dados[$campo] === '') {
            return null;
        }
        $id = $this->idCatalogo($dados, $campo);
        $this->exigir((bool)$this->sql('SELECT 1 FROM agb_imagem WHERE id=UNHEX(?) AND banca=UNHEX(?)',
            [$id, $banca])->fetchColumn(), 422, 'imagem');
        return $id;
    }

    private function operarCatalogo(string $acao, array $dados): array
    {
        $ator = $this->pessoa['id'];
        $banca = null;
        if (in_array($acao, self::MODERACAO, true)) {
            $op = $this->operador();
            $this->permitir('moderar_catalogo', $op['papel'] ?? '', 'administracao', '', $this->elevado($op));
            if ($acao === 'catalogoAdmin') {
                return $this->catalogoAdmin();
            }
        } elseif (in_array($acao,['bancaSolicitar','dadosPublicacao','publicarProduto'],true)) {
            $banca = $this->bancaPropria($this->pessoa);
            $membro = $this->sql('SELECT papel FROM agb_membro WHERE conta=? AND banca=UNHEX(?) AND ativo=1 FOR SHARE',
                [$ator,$banca])->fetchColumn();
            $this->permitir('editar',$membro ?: '',"banca:$banca",$membro ? $banca : '');
            if ($acao === 'dadosPublicacao') {
                return $this->dadosPublicacao($banca);
            }
        } else {
            $banca = $this->idCatalogo($dados, 'banca');
            $membro = $this->sql('SELECT papel FROM agb_membro WHERE conta=? AND banca=UNHEX(?) AND ativo=1 FOR SHARE',
                [$ator, $banca])->fetchColumn();
            $this->permitir(in_array($acao, ['bancaPainel', 'fotoVer'], true) ? 'consultar' : 'editar', $membro ?: '', "banca:$banca", $membro ? $banca : '');
            $this->exigir($_SESSION['espaco'] === 'vendedor' && $_SESSION['banca'] === $banca);
            if ($acao === 'bancaPainel') {
                return $this->painelBanca($banca);
            }
            if ($acao === 'fotoVer') {
                $id = $this->midiaCatalogo($dados, 'id', $banca);
                $bytes = $this->sql('SELECT bytes FROM agb_imagem WHERE id=UNHEX(?) AND banca=UNHEX(?)', [$id, $banca])->fetchColumn();
                $this->exigir(is_string($bytes), 404, 'ausente');
                return ['imagem' => base64_encode($bytes)];
            }
        }
        $chave = $this->idCatalogo($dados, 'chaveEnvio');
        $resumo = hash('sha256', json_encode([$acao, $dados], JSON_THROW_ON_ERROR), true);
        $anterior = $this->sql('SELECT resumo, resposta FROM agb_acao_catalogo WHERE ator=? AND chave=UNHEX(?)',
            [$ator, $chave])->fetch();
        if ($anterior) {
            $this->exigir(hash_equals($anterior['resumo'], $resumo), 409, 'alterado');
            return json_decode($anterior['resposta'], true, 8, JSON_THROW_ON_ERROR);
        }
        $resposta = match ($acao) {
            'bancaSolicitar' => $this->editarBanca($banca,$dados) + ['id'=>$banca],
            'publicarProduto' => $this->publicarProduto($banca,$dados),
            'classificarProduto' => $this->classificarProduto($banca,$dados),
            'bancaPerfil' => $this->editarBanca($banca, $dados),
            'foto' => $this->salvarImagem($banca, $dados),
            'fotoExcluir' => $this->excluirImagem($banca, $dados),
            'loteConferir', 'ofertaNova', 'ofertaRevisar', 'ofertaPublicar', 'ofertaPausar', 'produtoEditar', 'produtoExcluir', 'estoque' => $this->operarOferta($acao, $banca, $dados),
            default => $this->moderar($acao, $dados),
        };
        $this->sql('INSERT INTO agb_acao_catalogo VALUES (?, UNHEX(?), ?, ?)',
            [$ator, $chave, $resumo, json_encode($resposta, JSON_THROW_ON_ERROR)]);
        return $resposta;
    }

    private function editarBanca(string $banca, array $dados): array
    {
        $nome = $this->campo($dados, 'nome', 80);
        $ponto = $this->campo($dados, 'ponto', 200);
        $avatar = $this->midiaCatalogo($dados, 'avatar', $banca);
        $this->decidirCatalogo('banca');
        $this->sql('UPDATE agb_banca SET nome=? WHERE id=UNHEX(?)',[$nome,$banca]);
        $regiao = ($dados['regiao'] ?? '') === '' ? null : $this->idCatalogo($dados,'regiao');
        if ($regiao !== null) {
            $this->exigir((bool)$this->sql('SELECT 1 FROM agb_regiao WHERE id=UNHEX(?) AND ativa=1 FOR SHARE',[$regiao])->fetchColumn(),422,'campos');
        }
        $atualizado = $this->sql('UPDATE agb_banca_perfil SET retirada=?,avatar=COALESCE(UNHEX(?),avatar),
            regiao=COALESCE(UNHEX(?),regiao) WHERE banca=UNHEX(?)',[$ponto,$avatar,$regiao,$banca])->rowCount();
        if (!$atualizado && !$this->sql('SELECT 1 FROM agb_banca_perfil WHERE banca=UNHEX(?)',[$banca])->fetchColumn()) {
            $this->exigir($regiao !== null,422,'campos');
            $this->sql("INSERT INTO agb_banca_perfil (banca,regiao,retirada,solicitante,avatar,estado)
                VALUES (UNHEX(?),UNHEX(?),?,?,UNHEX(?),'habilitada')",[$banca,$regiao,$ponto,$this->pessoa['id'],$avatar]);
        }
        return [];
    }

    private function salvarImagem(string $banca, array $dados): array
    {
        $arquivo = $dados['arquivo'] ?? null;
        $this->exigir(is_string($arquivo) && strlen($arquivo) <= 5333336, 422, 'imagem');
        $this->exigir($this->sql('SELECT COUNT(*) FROM agb_imagem WHERE banca=UNHEX(?)', [$banca])->fetchColumn() < 60, 422, 'limiteImagens');
        $this->decidirCatalogo('foto');
        $imagem = Imagem::derivar($arquivo);
        $id = strtoupper(bin2hex(random_bytes(16)));
        $this->sql('INSERT INTO agb_imagem (id,banca,bytes,largura,altura) VALUES (UNHEX(?), UNHEX(?), ?, ?, ?)',
            [$id, $banca, $imagem['bytes'], $imagem['largura'], $imagem['altura']]);
        return ['id' => $id, 'largura' => $imagem['largura'], 'altura' => $imagem['altura']];
    }

    private function excluirImagem(string $banca, array $dados): array
    {
        $id = $this->idCatalogo($dados, 'id');
        $this->decidirCatalogo('foto');
        try {
            $q = $this->sql('DELETE FROM agb_imagem WHERE id=UNHEX(?) AND banca=UNHEX(?)', [$id, $banca]);
        } catch (\PDOException $erro) {
            if (($erro->errorInfo[1] ?? 0) === 1451) {
                $this->exigir(false, 409, 'imagemEmUso');
            }
            throw $erro;
        }
        $this->exigir($q->rowCount() === 1, 404, 'ausente');
        return [];
    }

    private function catalogoAdmin(): array
    {
        $regioes = $this->sql('SELECT HEX(id) AS id, nome, ativa FROM agb_regiao ORDER BY nome LIMIT 100')->fetchAll();
        $categorias = $this->sql('SELECT HEX(id) AS id, nome, unidade, exige_acucar FROM agb_categoria ORDER BY nome LIMIT 100')->fetchAll();
        $bancas = $this->sql('SELECT HEX(p.banca) AS id, b.nome, r.nome AS regiao, p.estado, p.retirada
            FROM agb_banca_perfil p JOIN agb_banca b ON b.id=p.banca JOIN agb_regiao r ON r.id=p.regiao
            ORDER BY p.estado, b.nome LIMIT 100')->fetchAll();
        return compact('regioes', 'categorias', 'bancas') + ['produtos'=>$this->referenciasCatalogo($banca),
            'categorias'=>$this->sql('SELECT HEX(id) AS id,nome,unidade FROM agb_categoria ORDER BY nome,id LIMIT 300')->fetchAll()];
    }

    private function moderar(string $acao, array $dados): array
    {
        $id = strtoupper(bin2hex(random_bytes(16)));
        switch ($acao) {
            case 'regiao':
                $this->decidirCatalogo('regiao');
                $this->sql('INSERT INTO agb_regiao (id,nome) VALUES (UNHEX(?),?)', [$id, $this->campo($dados, 'nome', 100)]);
                break;
            case 'regiaoEstado':
                $id = $this->idCatalogo($dados, 'id');
                $this->exigir((bool)$this->sql('SELECT 1 FROM agb_regiao WHERE id=UNHEX(?) FOR UPDATE', [$id])->fetchColumn(), 404, 'ausente');
                $this->decidirCatalogo('regiao');
                $this->sql('UPDATE agb_regiao SET ativa=? WHERE id=UNHEX(?)', [$this->inteiroCatalogo($dados, 'ativa', 0, 1), $id]);
                break;
            case 'categoria':
                $unidade = $this->campo($dados, 'unidade', 2);
                $this->exigir(in_array($unidade, ['g', 'ml', 'un'], true), 422, 'campos');
                $this->decidirCatalogo('categoria');
                $this->sql('INSERT INTO agb_categoria VALUES (UNHEX(?),?,?,?)',
                    [$id, $this->campo($dados, 'nome', 80), $unidade, $this->inteiroCatalogo($dados, 'acucar', 0, 1)]);
                break;
            case 'referencia':
                $categoria = $this->idCatalogo($dados, 'categoria');
                $unidade = $this->sql('SELECT unidade FROM agb_categoria WHERE id=UNHEX(?) FOR SHARE', [$categoria])->fetchColumn();
                $this->exigir(is_string($unidade), 422, 'campos');
                $this->decidirCatalogo('referencia');
                $this->sql('INSERT INTO agb_produto (id,nome,unidade) VALUES (UNHEX(?),?,?)',
                    [$id, $this->campo($dados, 'nome', 120), $unidade]);
                $this->sql('INSERT INTO agb_produto_referencia VALUES (UNHEX(?),UNHEX(?))', [$id, $categoria]);
                break;
            case 'bancaEstado':
                $id = $this->idCatalogo($dados, 'id');
                $estado = $this->campo($dados, 'estado');
                $regiao = $this->sql('SELECT r.ativa FROM agb_banca_perfil p JOIN agb_regiao r ON r.id=p.regiao
                    WHERE p.banca=UNHEX(?) FOR UPDATE', [$id])->fetchColumn();
                $this->exigir($regiao !== false && ($estado === 'suspensa' || ($estado === 'habilitada' && $regiao === 1)), 422, 'condicoes');
                $this->decidirCatalogo('habilitar');
                $this->sql('UPDATE agb_banca_perfil SET estado=? WHERE banca=UNHEX(?)', [$estado, $id]);
                if ($estado === 'suspensa') {
                    $this->sql('UPDATE agb_publicacao u JOIN agb_oferta o ON o.id=u.oferta_id
                        SET u.liberada=0 WHERE o.banca_id=UNHEX(?)', [$id]);
                }
                break;
        }
        $this->recurso = 'catalogo:' . $id;
        return compact('id');
    }
}
