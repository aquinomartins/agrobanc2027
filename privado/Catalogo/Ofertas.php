<?php
declare(strict_types=1);

namespace Agrobanc\Catalogo;

use DateTimeImmutable;
use DateTimeZone;

trait Ofertas
{
    private function dataOferta(array $dados, string $campo): DateTimeImmutable
    {
        $texto = $this->campo($dados, $campo, 16);
        $dia = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $texto, new DateTimeZone('America/Sao_Paulo'));
        $this->exigir($dia !== false && $dia->format('Y-m-d\TH:i') === $texto, 422, 'datas');
        return $dia->setTimezone(new DateTimeZone('UTC'));
    }

    private function termosOferta(string $banca, array $dados, array $produto): array
    {
        $inicio = $this->dataOferta($dados, 'inicio');
        $fim = $this->dataOferta($dados, 'fim');
        $limite = $this->dataOferta($dados, 'limite');
        $this->exigir($inicio < $fim && $limite <= $inicio && $limite->getTimestamp() > time(), 422, 'datas');
        $preco = $this->campo($dados, 'preco', 12);
        $this->exigir(preg_match('/^([0-9]{1,7})(?:[,.]([0-9]{1,2}))?$/D', $preco, $partes) === 1, 422, 'campos');
        $centavos = (int)$partes[1] * 100 + (int)str_pad($partes[2] ?? '', 2, '0');
        $this->exigir($centavos > 0, 422, 'campos');
        $minimo = $this->inteiroCatalogo($dados, 'minimo', 1, 1000000);
        $variedade = $this->campo($dados, 'variedade', 80);
        $embalagem = $this->campo($dados, 'embalagem', 80);
        $recado = ($dados['recado'] ?? '') === '' ? '' : $this->campo($dados, 'recado', 240);
        $acucar = $this->campo($dados, 'acucar');
        $this->exigir(in_array($acucar, $produto['exige_acucar'] ? ['sem', 'com', 'nao_informado'] : ['nao_aplicavel'], true), 422, 'campos');
        $modalidade = $this->campo($dados, 'modalidade');
        $this->exigir(in_array($modalidade, ['retirada', 'entrega_a_combinar'], true), 422, 'campos');
        $direta = $dados['compraDireta'] ?? '0';
        $this->exigir(in_array($direta, ['0','1'], true), 422, 'campos');
        $ponto = $this->campo($dados, 'ponto', 200);
        $capa = $this->midiaCatalogo($dados, 'capa', $banca);
        $foto = $this->midiaCatalogo($dados, 'segunda', $banca);
        $this->exigir($foto === null || ($capa !== null && $foto !== $capa), 422, 'imagem');
        return compact('inicio', 'fim', 'limite', 'centavos', 'minimo', 'variedade', 'embalagem', 'acucar',
            'modalidade', 'ponto', 'capa', 'foto', 'recado', 'direta');
    }

    private function produtoOferta(string $produto, string $banca): array
    {
        $valor = $this->sql('SELECT c.exige_acucar FROM agb_produto_referencia p
            LEFT JOIN agb_classificacao_banca cb ON cb.produto=p.produto AND cb.banca=UNHEX(?)
            JOIN agb_categoria c ON c.id=COALESCE(cb.categoria,p.categoria)
            WHERE p.produto=UNHEX(?) FOR SHARE', [$banca,$produto])->fetch();
        $this->exigir((bool)$valor, 422, 'campos');
        return $valor;
    }

    private function perfilOferta(string $banca): array
    {
        $p = $this->sql('SELECT b.estado, r.ativa FROM agb_banca_perfil b JOIN agb_regiao r ON r.id=b.regiao
            WHERE b.banca=UNHEX(?) FOR UPDATE OF b FOR SHARE OF r', [$banca])->fetch();
        $this->exigir((bool)$p, 422, 'condicoes');
        return $p;
    }

    private function loteOferta(string $banca, string $lote): array
    {
        $l = $this->sql('SELECT s.saldo, s.comprometido, HEX(l.produto_id) AS produto,p.unidade FROM agb_lote l
            JOIN agb_produto p ON p.id=l.produto_id JOIN agb_estoque s ON s.lote=l.id
            WHERE l.id=UNHEX(?) AND l.banca_id=UNHEX(?) FOR UPDATE OF s', [$lote, $banca])->fetch();
        $this->exigir((bool)$l, 404, 'ausente');
        return $l;
    }

    private function movimentarOferta(string $lote, string $tipo, int $quantidade, string $motivo, int $atual, int $comprometido = 0): array
    {
        $saldo = $atual + ($tipo === 'entrada' ? $quantidade : -$quantidade);
        $this->exigir($comprometido === 0 || $saldo >= $comprometido, 409, 'saldoComprometido');
        $this->decidirCatalogo('estoque', compact('saldo','comprometido'));
        $this->sql('UPDATE agb_estoque SET saldo=? WHERE lote=UNHEX(?)', [$saldo, $lote]);
        $id = strtoupper(bin2hex(random_bytes(16)));
        $this->sql('INSERT INTO agb_movimento (id,lote,autor,tipo,quantidade,motivo) VALUES (UNHEX(?),UNHEX(?),?,?,?,?)',
            [$id, $lote, $this->pessoa['id'], $tipo, $quantidade, $motivo]);
        return compact('id', 'saldo');
    }

    private function novaRevisao(string $id, string $banca, int $revisao, array $t, ?string $categoria = null, ?string $nome = null): void
    {
        $this->decidirCatalogo('rascunho');
        $agora = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s.u');
        $this->sql('INSERT INTO agb_oferta_revisao VALUES (UNHEX(?),?,?,?,?)',
            [$id, $revisao, $t['centavos'], $agora, $t['limite']->format('Y-m-d H:i:s')]);
        $this->sql('INSERT INTO agb_oferta_termos VALUES (UNHEX(?), ?, UNHEX(?), ?, ?, ?, ?, ?, ?, UNHEX(?), UNHEX(?))',
            [$id, $revisao, $banca, $t['variedade'], $t['embalagem'], $t['acucar'], $t['ponto'],
                $t['fim']->format('Y-m-d H:i:s'), $t['modalidade'], $t['capa'], $t['foto']]);
        if ($categoria !== null || $nome !== null) {
            $this->sql('INSERT INTO agb_oferta_catalogo (oferta,revisao,categoria,nome) VALUES (UNHEX(?),?,UNHEX(?),?)',
                [$id,$revisao,$categoria,$nome]);
        }
        if ($t['direta'] === '1') {
            $this->sql('INSERT INTO agb_venda_direta (oferta,revisao) VALUES (UNHEX(?),?)', [$id,$revisao]);
        }
        $inicio = $t['inicio']->format('Y-m-d H:i:s');
        if ($revisao === 1) {
            $this->sql('INSERT INTO agb_publicacao (oferta_id,revisao,retirada_utc,minimo,recado)
                VALUES (UNHEX(?),?,?,?,?)', [$id, $revisao, $inicio, $t['minimo'], $t['recado']]);
        } else {
            $this->sql('UPDATE agb_publicacao SET revisao=?, liberada=0, retirada_utc=?, minimo=?, recado=?
                WHERE oferta_id=UNHEX(?)', [$revisao, $inicio, $t['minimo'], $t['recado'], $id]);
        }
    }

    private function operarOferta(string $acao, string $banca, array $dados): array
    {
        $perfil = $this->perfilOferta($banca);
        if ($acao === 'loteConferir') {
            return $this->conferirLote($banca,$dados);
        }
        if ($acao === 'estoque') {
            $lote = $this->idCatalogo($dados, 'lote');
            $estoque = $this->loteOferta($banca, $lote);
            $saldo = $this->inteiroCatalogo($dados, 'saldoAtual', 0, 1000000);
            $this->exigir($saldo === $estoque['saldo'], 409, 'alterado');
            $tipo = $this->campo($dados, 'tipo');
            $this->exigir(in_array($tipo, ['entrada', 'perda', 'venda_externa'], true), 422, 'campos');
            $this->recurso = "lote:$lote";
            $quantidade = $this->inteiroCatalogo($dados,'quantidade',1,1000000);
            $motivo = $this->campo($dados,'motivo',160);
            $this->exigir($tipo === 'entrada' || !$this->loteComOcorrencia($lote),409,'loteBloqueado');
            if ($tipo === 'perda' && $quantidade <= $saldo && $saldo-$quantidade < $estoque['comprometido']) {
                return $this->registrarFalta($lote,$estoque,$saldo-$quantidade,$this->idCatalogo($dados,'chaveEnvio'));
            }
            return $this->movimentarOferta($lote,$tipo,$quantidade,$motivo,$saldo,$estoque['comprometido']);
        }
        if ($acao === 'ofertaNova') {
            return $this->criarOferta($banca, $dados);
        }

        $id = $this->idCatalogo($dados, 'oferta');
        $o = $this->sql('SELECT u.revisao,u.minimo,u.liberada, UNIX_TIMESTAMP(r.fim_utc) AS limite, t.capa,
            HEX(oc.categoria) AS categoria, oc.nome, HEX(o.lote_id) AS lote FROM agb_oferta o JOIN agb_publicacao u ON u.oferta_id=o.id
            JOIN agb_oferta_revisao r ON o.id=r.oferta_id AND u.revisao=r.revisao
            JOIN agb_oferta_termos t ON o.id=t.oferta AND t.revisao=u.revisao
            LEFT JOIN agb_oferta_catalogo oc ON oc.oferta=o.id AND oc.revisao=u.revisao
            WHERE o.id=UNHEX(?) AND o.banca_id=UNHEX(?) FOR UPDATE OF u',
            [$id, $banca])->fetch();
        $this->exigir((bool)$o, 404, 'ausente');
        $revisao = $this->inteiroCatalogo($dados, 'revisao', 1, 2147483646);
        $this->exigir($o['revisao'] === $revisao, 409, 'alterado');
        $this->recurso = "oferta:$id";
        $this->exigir(!$this->sql('SELECT 1 FROM agb_oferta_arquivada WHERE oferta=UNHEX(?) FOR SHARE',[$id])->fetchColumn(),404,'ausente');
        if (in_array($acao,['ofertaPausar','produtoExcluir'],true)) {
            $this->decidirCatalogo('pausar');
            $this->sql('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=UNHEX(?)', [$id]);
            if ($acao === 'produtoExcluir') {
                $this->sql('INSERT INTO agb_oferta_arquivada (oferta) VALUES (UNHEX(?))',[$id]);
            }
            return compact('id', 'revisao');
        }
        $lote = $this->loteOferta($banca, $o['lote']);
        if (in_array($acao,['ofertaRevisar','produtoEditar'],true)) {
            $categoria = $this->categoriaDoFormulario($dados,$lote['unidade']);
            if (!$categoria && $o['categoria']) {
                $categoria = $this->sql('SELECT HEX(id) AS id,exige_acucar FROM agb_categoria WHERE id=UNHEX(?)',[$o['categoria']])->fetch();
            }
            $nome = $acao === 'produtoEditar' ? $this->campo($dados,'nomeProduto',120) : $o['nome'];
            $classificacao = $categoria ?: $this->produtoOferta($lote['produto'],$banca);
            if ($acao === 'produtoEditar') {
                if (!$classificacao['exige_acucar']) $dados['acucar'] = 'nao_aplicavel';
                elseif (($dados['acucar'] ?? '') === 'nao_aplicavel') $dados['acucar'] = 'nao_informado';
            }
            $t = $this->termosOferta($banca, $dados, $classificacao);
            $this->novaRevisao($id, $banca, ++$revisao, $t, $categoria['id'] ?? null, $nome);
            if ($acao === 'produtoEditar' && $o['liberada']) {
                return $this->operarOferta('ofertaPublicar',$banca,['oferta'=>$id,'revisao'=>$revisao]);
            }
        } else {
            $this->exigir(!$this->loteComOcorrencia($o['lote']),409,'loteBloqueado');
            $this->decidirCatalogo('publicar', [
                'banca' => $perfil['estado'], 'regiao' => (bool)$perfil['ativa'], 'completa' => $o['capa'] !== null,
                'saldo' => $lote['saldo'] - $lote['comprometido'], 'minimo' => $o['minimo'], 'limite' => (int)$o['limite'],
            ]);
            $this->sql('UPDATE agb_publicacao SET liberada=1 WHERE oferta_id=UNHEX(?)', [$id]);
        }
        return compact('id', 'revisao');
    }

    private function criarOferta(string $banca, array $dados, ?string $categoria = null): array
    {
        $existente = !empty($dados['lote']);
        $lote = $existente ? $this->idCatalogo($dados, 'lote') : strtoupper(bin2hex(random_bytes(16)));
        $produto = $existente ? $this->loteOferta($banca, $lote)['produto'] : $this->idCatalogo($dados, 'produto');
        $classificacao = $categoria ? $this->sql('SELECT exige_acucar FROM agb_categoria WHERE id=UNHEX(?)',[$categoria])->fetch()
            : $this->produtoOferta($produto,$banca);
        $t = $this->termosOferta($banca, $dados, $classificacao);
        $this->decidirCatalogo('rascunho');
        if (!$existente) {
            $conteudo = $this->inteiroCatalogo($dados, 'conteudo', 1, 1000000);
            $saldo = $this->inteiroCatalogo($dados, 'saldo', 0, 1000000);
            $this->sql('INSERT INTO agb_lote (id,banca_id,produto_id,conteudo) VALUES (UNHEX(?),UNHEX(?),UNHEX(?),?)',
                [$lote, $banca, $produto, $conteudo]);
            $this->sql('INSERT INTO agb_estoque (lote) VALUES (UNHEX(?))', [$lote]);
            if ($saldo > 0) {
                $this->movimentarOferta($lote, 'entrada', $saldo, 'Saldo inicial', 0);
            }
        }
        $id = strtoupper(bin2hex(random_bytes(16)));
        $this->recurso = "oferta:$id";
        $this->sql('INSERT INTO agb_oferta (id,banca_id,lote_id) VALUES (UNHEX(?),UNHEX(?),UNHEX(?))', [$id, $banca, $lote]);
        $this->novaRevisao($id, $banca, 1, $t, $categoria);
        return ['id' => $id, 'lote' => $lote, 'revisao' => 1];
    }
}
