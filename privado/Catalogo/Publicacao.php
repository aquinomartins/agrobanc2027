<?php
declare(strict_types=1);

namespace Agrobanc\Catalogo;

use PDOException;

trait Publicacao
{
    private function bancaPropria(array $conta): string
    {
        $id = $this->sql('SELECT HEX(banca) FROM agb_banca_perfil WHERE solicitante=?',[$conta['id']])->fetchColumn();
        if ($id) {
            return $id;
        }
        // Reaproveita um vínculo de titular preexistente que ainda não tem perfil.
        $id = $this->sql("SELECT HEX(m.banca) FROM agb_membro m LEFT JOIN agb_banca_perfil p ON p.banca=m.banca
            WHERE m.conta=? AND m.papel='titular' AND m.ativo=1 AND p.banca IS NULL ORDER BY m.banca LIMIT 1 FOR SHARE",
            [$conta['id']])->fetchColumn();
        if (!$id) {
            $id = strtoupper(bin2hex(random_bytes(16)));
            $this->sql('INSERT INTO agb_banca (id,nome) VALUES (UNHEX(?),?)',[$id,$conta['nome']]);
            $this->sql("INSERT INTO agb_membro (conta,banca,papel) VALUES (?,UNHEX(?),'titular')",[$conta['id'],$id]);
        }
        $this->sql("INSERT INTO agb_banca_perfil (banca,regiao,retirada,estado,solicitante)
            SELECT UNHEX(?),id,'','habilitada',? FROM agb_regiao WHERE nome='Região a definir'",[$id,$conta['id']]);
        return $id;
    }

    private function dadosPublicacao(string $banca): array
    {
        $perfil = $this->sql('SELECT b.nome,p.retirada,p.estado,r.nome AS localidade
            FROM agb_banca b JOIN agb_banca_perfil p ON p.banca=b.id JOIN agb_regiao r ON r.id=p.regiao
            WHERE b.id=UNHEX(?)',[$banca])->fetch();
        $categorias = $this->sql('SELECT HEX(id) AS id,nome,unidade FROM agb_categoria ORDER BY nome,id LIMIT 300')->fetchAll();
        return compact('banca','perfil','categorias');
    }

    private function categoriaSugerida(string $nome, string $unidade): array
    {
        $nome = mb_strtolower($nome);
        $opcoes = match ($unidade) {
            'g' => [
                '/\b(polpa|a[çc]a[ií])\b/u'=>'Polpas',
                '/\b(alface|banana|batata|cebola|feij[aã]o|fruta|ma[çc][aã]|manga|pera|tomate|uva)\b/u'=>'Frutas e hortaliças',
            ],
            'un' => ['/\bovos?\b/u'=>'Ovos'],
            'ml' => ['/\b([aá]gua|bebida|ch[aá]|leite|suco)\b/u'=>'Bebidas'],
        };
        foreach ($opcoes as $padrao=>$categoria) {
            if (preg_match($padrao,$nome)) {
                $linha = $this->sql('SELECT HEX(id) AS id,exige_acucar FROM agb_categoria WHERE nome=? AND unidade=?',
                    [$categoria,$unidade])->fetch();
                if ($linha) {
                    return $linha;
                }
            }
        }
        $nome = ['g'=>'Outros por peso','ml'=>'Outros por volume','un'=>'Outros por unidade'][$unidade];
        $linha = $this->sql('SELECT HEX(id) AS id,exige_acucar FROM agb_categoria WHERE nome=? AND unidade=?',[$nome,$unidade])->fetch();
        $this->exigir((bool)$linha,503,'indisponivel');
        return $linha;
    }

    private function categoriaDoFormulario(array $dados, string $unidade): ?array
    {
        if (($dados['novaCategoria'] ?? '') !== '') {
            $nome = preg_replace('/\s+/u',' ',$this->campo($dados,'novaCategoria',80));
            $this->decidirCatalogo('categoria');
            try {
                $this->sql('INSERT INTO agb_categoria (id,nome,unidade,exige_acucar) VALUES (UNHEX(?),?,?,0)',
                    [bin2hex(random_bytes(16)), $nome, $unidade]);
            } catch (PDOException $erro) {
                if (($erro->errorInfo[1] ?? 0) !== 1062) throw $erro;
            }
            $categoria = $this->sql('SELECT HEX(id) AS id,exige_acucar,unidade FROM agb_categoria WHERE nome=? FOR SHARE',[$nome])->fetch();
            $this->exigir($categoria && $categoria['unidade'] === $unidade,422,'categoriaUnidade');
            return $categoria;
        }
        if (($dados['categoria'] ?? '') === '') return null;
        $categoria = $this->sql('SELECT HEX(id) AS id,exige_acucar FROM agb_categoria WHERE id=UNHEX(?) AND unidade=?',
            [$this->idCatalogo($dados,'categoria'),$unidade])->fetch();
        $this->exigir((bool)$categoria,422,'categoriaUnidade');
        return $categoria;
    }

    private function produtoLivre(string $banca, array $dados): array
    {
        $nome = preg_replace('/\s+/u',' ',$this->campo($dados,'nomeProduto',120));
        $unidade = $this->campo($dados,'unidade',2);
        $this->exigir(in_array($unidade,['g','ml','un'],true),422,'campos');
        $produto = $this->sql('SELECT HEX(id) FROM agb_produto WHERE nome=? AND unidade=?',[$nome,$unidade])->fetchColumn();
        $base = $produto ? $this->sql('SELECT HEX(c.id) AS id,c.exige_acucar FROM agb_produto_referencia r
            JOIN agb_categoria c ON c.id=r.categoria WHERE r.produto=UNHEX(?)',[$produto])->fetch() : false;
        $selecionada = $this->categoriaDoFormulario($dados, $unidade);
        $anterior = $produto ? $this->sql('SELECT HEX(c.id) AS id,c.exige_acucar,p.origem
            FROM agb_classificacao_banca p JOIN agb_categoria c ON c.id=p.categoria
            WHERE p.banca=UNHEX(?) AND p.produto=UNHEX(?)',[$banca,$produto])->fetch() : false;
        $categoria = $selecionada ?? ($anterior ?: $base ?: $this->categoriaSugerida($nome,$unidade));
        $this->decidirCatalogo('referencia');
        if (!$produto) {
            $produto = strtoupper(bin2hex(random_bytes(16)));
            try {
                $this->sql('INSERT INTO agb_produto (id,nome,unidade) VALUES (UNHEX(?),?,?)',[$produto,$nome,$unidade]);
            } catch (PDOException $erro) {
                if (($erro->errorInfo[1] ?? 0)!==1062) {
                    throw $erro;
                }
                $produto = $this->sql('SELECT HEX(id) FROM agb_produto WHERE nome=? AND unidade=? FOR SHARE',[$nome,$unidade])->fetchColumn();
                $this->exigir((bool)$produto,409,'alterado');
            }
        }
        try {
            $this->sql('INSERT INTO agb_produto_referencia (produto,categoria) VALUES (UNHEX(?),UNHEX(?))',[$produto,$categoria['id']]);
        } catch (PDOException $erro) {
            if (($erro->errorInfo[1] ?? 0)!==1062) {
                throw $erro;
            }
        }
        if (!$anterior) {
            $this->gravarClassificacao($banca,$produto,$categoria['id'],$selecionada ? 'confirmada' : 'sugerida');
        }
        return ['produto'=>$produto,'categoria'=>$selecionada['id'] ?? null,'acucar'=>(bool)$categoria['exige_acucar']];
    }

    private function gravarClassificacao(string $banca, string $produto, string $categoria, string $origem): void
    {
        $this->sql('INSERT INTO agb_classificacao_banca (banca,produto,categoria,origem) VALUES (UNHEX(?),UNHEX(?),UNHEX(?),?)
            ON DUPLICATE KEY UPDATE categoria=UNHEX(?),origem=?',[$banca,$produto,$categoria,$origem,$categoria,$origem]);
    }

    private function classificarProduto(string $banca, array $dados): array
    {
        $produto = $this->idCatalogo($dados,'produto');
        $categoria = $this->idCatalogo($dados,'categoria');
        $permitida = $this->sql('SELECT 1 FROM agb_lote l JOIN agb_produto p ON p.id=l.produto_id
            JOIN agb_categoria c ON c.id=UNHEX(?) AND c.unidade=p.unidade
            WHERE l.banca_id=UNHEX(?) AND l.produto_id=UNHEX(?) LIMIT 1 FOR SHARE',[$categoria,$banca,$produto])->fetchColumn();
        $this->exigir((bool)$permitida,422,'campos');
        $this->decidirCatalogo('referencia');
        $this->gravarClassificacao($banca,$produto,$categoria,'confirmada');
        return ['categoria'=>$categoria];
    }

    private function publicarProduto(string $banca, array $dados): array
    {
        $perfil = $this->perfilOferta($banca);
        $this->exigir($perfil['estado']==='habilitada' && $perfil['ativa'],422,'condicoes');
        $produto = $this->produtoLivre($banca,$dados);
        $ponto = $this->campo($dados,'ponto',200);
        $localidade = ($dados['localidade'] ?? '') === '' ? '' : $this->campo($dados,'localidade',100);
        if ($localidade !== '') {
            $regiao = $this->regiaoLivre($localidade);
            $this->sql('UPDATE agb_banca_perfil SET regiao=UNHEX(?),retirada=? WHERE banca=UNHEX(?)',[$regiao,$ponto,$banca]);
        } else {
            $this->sql('UPDATE agb_banca_perfil SET retirada=? WHERE banca=UNHEX(?)',[$ponto,$banca]);
        }
        $capa = $this->salvarImagem($banca,$dados)['id'];
        $termos = [
            'produto'=>$produto['produto'],'capa'=>$capa,'lote'=>'','minimo'=>1,
            'acucar'=>$produto['acucar'] ? ($dados['acucar'] ?? 'nao_informado') : 'nao_aplicavel',
            'variedade'=>($dados['variedade'] ?? '') ?: 'Padrão',
            'embalagem'=>($dados['embalagem'] ?? '') ?: 'Pacote',
            'compraDireta'=>($dados['compraDireta'] ?? '1'),
        ] + $dados;
        $nova = $this->criarOferta($banca,$termos,$produto['categoria']);
        $this->operarOferta('ofertaPublicar',$banca,['oferta'=>$nova['id'],'revisao'=>1]);
        return $nova + ['banca'=>$banca];
    }

    private function regiaoLivre(string $nome): string
    {
        $id = $this->sql('SELECT HEX(id) FROM agb_regiao WHERE nome=? AND ativa=1',[$nome])->fetchColumn();
        if (!$id) {
            try {
                $id = strtoupper(bin2hex(random_bytes(16)));
                $this->sql('INSERT INTO agb_regiao (id,nome) VALUES (UNHEX(?),?)',[$id,$nome]);
            } catch (PDOException $erro) {
                if (($erro->errorInfo[1] ?? 0)!==1062) {
                    throw $erro;
                }
                $id = $this->sql('SELECT HEX(id) FROM agb_regiao WHERE nome=? AND ativa=1 FOR SHARE',[$nome])->fetchColumn();
                $this->exigir((bool)$id,422,'condicoes');
            }
        }
        return $id;
    }
}
