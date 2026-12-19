<?php
declare(strict_types=1);

namespace Agrobanc\Feira;

use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\{Decisao, Tipo};
use DateTimeImmutable;
use PDOStatement;
use Throwable;

trait Descoberta
{
    private function sql(string $sql, array $valores): PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($valores);
        return $q;
    }

    private function iniciarPar(Decisao $d, array $fatos, array $linhas, string $sessao): array
    {
        $contexto = $fatos['contexto'];
        $assinatura = hash('sha256', json_encode($fatos, JSON_THROW_ON_ERROR));
        $vistas = json_encode($d->valores['ordem'], JSON_THROW_ON_ERROR);
        $expira = $d->validade->format('Y-m-d H:i:s');
        $this->db->beginTransaction();
        try {
            $this->sql('INSERT INTO agb_descoberta VALUES (UNHEX(?),UNHEX(?),UNHEX(?),?,?)
                ON DUPLICATE KEY UPDATE contexto=agb_descoberta.contexto', [$contexto,$assinatura,$d->id,$vistas,$expira]);
            $linha = $this->sql('SELECT LOWER(HEX(atual)) atual, LOWER(HEX(assinatura)) assinatura,
                expira>UTC_TIMESTAMP() vigente FROM agb_descoberta WHERE contexto=UNHEX(?) FOR UPDATE', [$contexto])->fetch();
            if (!$linha['vigente'] || $linha['assinatura'] !== $assinatura) {
                // Uma revisão antiga não volta a valer se o catálogo mudar e depois recuperar os valores.
                $fatos['substitui'] = $linha['atual'];
                $d = $this->motor->pedir(Tipo::Ordenacao, 'publico', 'feira', 1, $d->contexto->instante, $fatos, false, $sessao);
                $this->guardar($d, $fatos, $sessao, $fatos['motivos']);
                $this->sql('UPDATE agb_descoberta SET assinatura=UNHEX(?),atual=UNHEX(?),vistas=?,expira=?
                    WHERE contexto=UNHEX(?)', [$assinatura,$d->id,$vistas,$expira,$contexto]);
                $linha['atual'] = $d->id;
            }
            $par = $linha['atual'] === $d->id ? self::projetar($d, $linhas, $contexto, $fatos) : $this->consultar($linha['atual'], $sessao);
            $this->db->commit();
            return $par;
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    public function trocar(array $entrada, string $sessao): array
    {
        $id = Entrada::id($entrada['id'] ?? null);
        $contexto = Entrada::id($entrada['contexto'] ?? null);
        $posicao = $entrada['posicao'] ?? null;
        $revisao = $entrada['revisao'] ?? null;
        $chave = $entrada['chave'] ?? null;
        $mantida = $entrada['mantida'] ?? null;
        $substituida = $entrada['substituida'] ?? null;
        if (!in_array($posicao, [1,2], true) || !is_int($revisao) || !is_string($chave)
            || !preg_match('/^[a-f0-9]{32}$/D', $chave) || !is_string($mantida) || !is_string($substituida)) {
            throw new Falha(400, 'troca', '');
        }
        if (!hash_equals(hash_hmac('sha256', $id, $sessao), Entrada::id($entrada['token'] ?? null))) {
            throw new Falha(403, 'origem', '');
        }
        $pedido = hash('sha256', json_encode([$id,$contexto,$posicao,$revisao,$mantida,$substituida], JSON_THROW_ON_ERROR));
        $this->db->beginTransaction();
        try {
            $c = $this->sql('SELECT LOWER(HEX(d.atual)) atual, d.vistas, d.expira>UTC_TIMESTAMP() vigente
                FROM agb_descoberta d JOIN agb_comparacao p ON p.id=d.atual
                WHERE d.contexto=UNHEX(?) AND p.sessao=UNHEX(?) FOR UPDATE OF d', [$contexto,$sessao])->fetch();
            if (!$c || !$c['vigente']) {
                throw new Falha(409, 'atualizar', '');
            }
            $anterior = $this->sql('SELECT LOWER(HEX(pedido)) pedido,resultado,LOWER(HEX(par)) par
                FROM agb_troca WHERE contexto=UNHEX(?) AND chave=UNHEX(?)', [$contexto,$chave])->fetch();
            if ($anterior) {
                if ($pedido !== $anterior['pedido'] || $anterior['par'] !== $c['atual']) {
                    throw new Falha(409, 'atualizar', '');
                }
                $par = $this->consultar($anterior['par'], $sessao);
                $this->db->commit();
                return ['resultado' => $anterior['resultado'], 'par' => $par];
            }
            if ($id !== $c['atual']) {
                throw new Falha(409, 'atualizar', '');
            }
            $par = $this->consultar($id, $sessao);
            $anteriores = array_column($par['itens'], 'id');
            if ($par['revisao'] !== $revisao || count($anteriores) !== 2 || $anteriores[2-$posicao] !== $mantida
                || $anteriores[$posicao-1] !== $substituida) {
                throw new Falha(409, 'atualizar', '');
            }
            $memoria = $this->sql('SELECT memoria FROM agb_comparacao WHERE id=UNHEX(?)', [$id])->fetchColumn();
            $base = json_decode($memoria, true, 32, JSON_THROW_ON_ERROR)['fatos'];
            if (($base['fixa'] ?? $mantida) !== $mantida) {
                throw new Falha(409, 'atualizar', '');
            }
            $linhas = $this->catalogo->atuais(array_column($base['ofertas'], 'id'), true);
            $ofertas = [];
            foreach ($base['ofertas'] as $antes) {
                $o = $antes['id'];
                if (isset($linhas[$o]) && self::fatos($linhas[$o], $antes['demanda'], 'retirada', isset($antes['categoria_id'])) === $antes) {
                    $ofertas[] = $antes;
                } elseif (in_array($o, $anteriores, true)) {
                    throw new Falha(409, 'atualizar', '');
                }
            }
            $vistas = json_decode($c['vistas'], true, 4, JSON_THROW_ON_ERROR);
            $fatos = compact('contexto','ofertas','vistas','anteriores','posicao') + ['modo' => $base['modo'], 'anterior' => $id, 'circular'=>true]
                + array_intersect_key($base,['fixa'=>true]);
            $d = $this->motor->pedir(Tipo::Troca, 'publico', 'feira', $revisao+1, new DateTimeImmutable(), $fatos, false, $sessao);
            $this->guardar($d, $fatos, $sessao, []);
            $resultado = $d->valores['criterio'] === 'sem_alternativa' ? 'sem_alternativa' : 'trocada';
            if ($resultado === 'trocada') {
                $vistas = ($d->valores['reiniciarCiclo'] ?? false) ? $d->valores['ordem'] : [...$vistas, $d->valores['ordem'][$posicao-1]];
                $this->sql('UPDATE agb_descoberta SET atual=UNHEX(?),vistas=? WHERE contexto=UNHEX(?)',
                    [$d->id,json_encode($vistas, JSON_THROW_ON_ERROR),$contexto]);
                $par = self::projetar($d, $linhas, $contexto, $fatos);
            }
            $this->sql('INSERT INTO agb_troca VALUES (UNHEX(?),UNHEX(?),UNHEX(?),UNHEX(?),?,UNHEX(?))',
                [$contexto,$chave,$pedido,$d->id,$resultado,$par['id']]);
            $this->db->commit();
            return compact('resultado','par');
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}
