<?php
declare(strict_types=1);

namespace Agrobanc\Contas;

use Agrobanc\Feira\Catalogo;
use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;

require_once __DIR__ . '/../Feira/Catalogo.php';

trait Colecao
{
    private function colecao(): array
    {
        if (!$this->pessoa) {
            return ['autenticada' => false];
        }
        $conta = $this->pessoa['id'];
        $favoritos = $this->sql('SELECT HEX(f.oferta) id, HEX(b.id) banca, b.nome vendedor, COALESCE(oc.nome,p.nome) AS nome, f.revisao
            FROM agb_favorito f JOIN agb_oferta o ON o.id=f.oferta JOIN agb_banca b ON b.id=o.banca_id
            JOIN agb_lote l ON l.id=o.lote_id JOIN agb_produto p ON p.id=l.produto_id
            JOIN agb_publicacao u ON u.oferta_id=o.id
            LEFT JOIN agb_oferta_catalogo oc ON oc.oferta=o.id AND oc.revisao=u.revisao
            WHERE f.conta=? ORDER BY nome,b.nome,f.oferta', [$conta])->fetchAll();
        $atuais = $favoritos ? (new Catalogo($this->db))->atuais(array_column($favoritos, 'id')) : [];
        foreach ($favoritos as &$favorito) {
            $favorito['disponivel'] = isset($atuais[$favorito['id']]);
            $favorito['revisada'] = $favorito['disponivel'] && $atuais[$favorito['id']]['revisao'] !== $favorito['revisao'];
        }
        $bancas = $this->sql('SELECT HEX(b.id) id,b.nome FROM agb_seguimento s JOIN agb_banca b ON b.id=s.banca
            WHERE s.conta=? ORDER BY b.nome,b.id', [$conta])->fetchAll();
        $estatistica = $this->sql('SELECT estatistica FROM agb_preferencia_feira WHERE conta=?', [$conta])->fetchColumn() ?: 'unitario';
        return compact('favoritos','bancas','estatistica') + ['autenticada' => true];
    }

    private function interagir(string $operacao, array $dados): array
    {
        $titular = $this->pessoa['id'];
        $recurso = 'conta:' . $titular;
        $ativo = $dados['ativo'] ?? null;
        if ($operacao === 'estatistica') {
            $alvo = $dados['valor'] ?? '';
            $this->exigir(in_array($alvo, ['unitario','total','retirada'], true), 422, 'campos');
        } else {
            $alvo = $dados['id'] ?? '';
            $this->exigir(is_string($alvo) && preg_match('/^[A-F0-9]{32}$/D', $alvo) && is_bool($ativo), 422, 'campos');
        }
        $revisao = $dados['revisao'] ?? null;
        $autorizada = true;
        if ($operacao === 'favorito' && $ativo) {
            $linha = (new Catalogo($this->db))->atuais([$alvo], true)[$alvo] ?? [];
            $autorizada = is_int($revisao) && ($linha['revisao'] ?? null) === $revisao;
        } elseif ($operacao === 'seguir' && $ativo) {
            $autorizada = (bool)$this->sql("SELECT 1 FROM agb_banca_perfil b JOIN agb_regiao r ON r.id=b.regiao
                WHERE b.banca=UNHEX(?) AND b.estado='habilitada' AND r.ativa=1 FOR SHARE", [$alvo])->fetchColumn();
        }
        $motor = new Motor([new Politica($recurso, 0, 253402300799, 0, 0)]);
        $d = $motor->pedir(Tipo::Interacao, $titular, $recurso, $this->pessoa['geracao'], new DateTimeImmutable(),
            compact('titular','operacao','alvo','ativo','revisao','autorizada'));
        $this->exigir($d->permitida, 409, 'alterado');
        if ($operacao === 'estatistica') {
            $this->sql('INSERT INTO agb_preferencia_feira VALUES (?,?) ON DUPLICATE KEY UPDATE estatistica=?', [$titular,$alvo,$alvo]);
        } else {
            [$tabela,$campo] = $operacao === 'favorito' ? ['agb_favorito','oferta'] : ['agb_seguimento','banca'];
            if (!$ativo) {
                $this->sql("DELETE FROM $tabela WHERE conta=? AND $campo=UNHEX(?)", [$titular,$alvo]);
            } elseif (!$this->sql("SELECT 1 FROM $tabela WHERE conta=? AND $campo=UNHEX(?)", [$titular,$alvo])->fetchColumn()) {
                $this->exigir($this->sql("SELECT COUNT(*) FROM $tabela WHERE conta=?", [$titular])->fetchColumn() < 200, 422, 'colecaoCheia');
                if ($operacao === 'favorito') {
                    $this->sql('INSERT INTO agb_favorito VALUES (?,UNHEX(?),?,UNHEX(?))', [$titular,$alvo,$revisao,$d->id]);
                } else {
                    $this->sql('INSERT INTO agb_seguimento VALUES (?,UNHEX(?),UNHEX(?))', [$titular,$alvo,$d->id]);
                }
            }
        }
        return $this->colecao();
    }
}
