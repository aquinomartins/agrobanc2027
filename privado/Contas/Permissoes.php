<?php
declare(strict_types=1);

namespace Agrobanc\Contas;

trait Permissoes
{
    private function operador(): array|false
    {
        if (!$this->cfg['chaves']) {
            return false;
        }
        return $this->sql('SELECT o.papel, o.chave, HEX(o.versao) AS versao, k.credencial FROM agb_operador o
            JOIN agb_chave k ON k.id=o.chave AND k.conta=o.conta
            WHERE o.conta=? AND o.revogado IS NULL AND o.valido_ate>UTC_TIMESTAMP() AND k.revogada IS NULL FOR UPDATE',
            [$this->pessoa['id']])->fetch();
    }

    private function elevado(array|false $op): bool
    {
        $prova = $_SESSION['admin'] ?? null;
        return $op && $prova && $prova['ate'] > time() && $prova['chave'] === $op['chave']
            && $prova['papel'] === $op['papel'] && $prova['versao'] === $op['versao'] && $_SESSION['espaco'] === 'administracao';
    }

    private function espacos(string $acao, array $dados): array
    {
        $id = $this->pessoa['id'];
        if ($acao === 'nome') {
            $this->reautenticar($dados);
            $this->sql('UPDATE agb_conta SET nome=? WHERE id=?', [$this->campo($dados, 'nome', 80), $id]);
            return [];
        }
        if ($acao === 'solicitar') {
            $this->reautenticar($dados);
            $tipo = $this->campo($dados, 'tipo');
            $this->exigir(in_array($tipo, ['acesso', 'correcao', 'exclusao', 'oposicao', 'portabilidade', 'revisao'], true));
            $protocolo = bin2hex(random_bytes(16));
            $this->sql('INSERT INTO agb_direito (id,conta,tipo) VALUES (?,?,?)', [$protocolo, $id, $tipo]);
            $this->recurso = "direito:$protocolo";
            return compact('protocolo');
        }
        if (in_array($acao, ['perfil', 'banca', 'renomear'], true)) {
            $espaco = $acao === 'perfil' ? $this->campo($dados, 'espaco') : 'vendedor';
            $this->exigir(in_array($espaco, ['vendedor', 'comprador'], true));
            if ($espaco === 'vendedor') {
                $banca = $this->campo($dados, 'banca');
                $this->exigir(preg_match('/^[A-F0-9]{32}$/D', $banca) === 1);
                $membro = $this->sql('SELECT m.papel, HEX(m.banca) AS vinculo, b.nome FROM agb_membro m
                    JOIN agb_banca b ON m.banca=b.id WHERE m.conta=? AND m.banca=UNHEX(?) AND m.ativo=1 FOR SHARE',
                    [$id, $banca])->fetch();
                $this->permitir($acao === 'renomear' ? 'editar' : 'consultar', $membro['papel'] ?? '',
                    "banca:$banca", $membro['vinculo'] ?? '');
                if ($acao !== 'perfil') {
                    $this->exigir($_SESSION['espaco'] === 'vendedor' && $_SESSION['banca'] === $banca);
                    if ($acao === 'renomear') {
                        $this->reautenticar($dados);
                        $this->decidirCatalogo('banca');
                        $nome = $this->campo($dados, 'nome', 80);
                        if ($this->sql('UPDATE agb_banca SET nome=? WHERE id=UNHEX(?)', [$nome, $banca])->rowCount() > 0) {
                            $this->revisarPerfil($banca);
                        }
                        return [];
                    }
                    return $membro;
                }
            }
            unset($_SESSION['admin'], $_SESSION['banca']);
            $_SESSION['espaco'] = $espaco;
            $_SESSION['banca'] = $banca ?? null;
            $this->renovar();
            return [];
        }
        $op = $this->operador();
        $this->permitir($acao, $op['papel'] ?? '', 'administracao', '', $this->elevado($op));
        if ($acao === 'operadores') {
            return ['itens' => $this->sql('SELECT conta,papel,valido_ate FROM agb_operador
                WHERE revogado IS NULL AND conta<>? ORDER BY valido_ate LIMIT 100', [$id])->fetchAll()];
        }
        if ($acao === 'retirar') {
            $alvo = $this->campo($dados, 'id');
            $this->exigir($id !== $alvo && $this->sql('UPDATE agb_operador SET revogado=UTC_TIMESTAMP()
                WHERE conta=? AND revogado IS NULL', [$alvo])->rowCount() === 1);
            $this->recurso = "operador:$alvo";
            return [];
        }
        if ($acao === 'auditoria') {
            return ['itens' => $this->sql('SELECT instante, ator, papel, acao, recurso, motivo, requisicao
                FROM agb_evento_acesso ORDER BY id DESC LIMIT 100')->fetchAll()];
        }
        if ($acao === 'comparacaoAuditar') {
            $idComparacao = $this->campo($dados, 'id', 64);
            $this->exigir(preg_match('/^[a-f0-9]{64}$/D', $idComparacao) === 1, 422, 'campos');
            $r = $this->sql('SELECT memoria, motivos, criada, expira FROM agb_comparacao WHERE id=UNHEX(?)',
                [$idComparacao])->fetch();
            $this->exigir((bool)$r, 404, 'ausente');
            $d = \Agrobanc\Nucleo\Motor::reproduzir($r['memoria'], $idComparacao);
            $vistos = $this->sql('SELECT posicao, evento, ocorrida FROM agb_exposicao WHERE comparacao=UNHEX(?)
                ORDER BY posicao, evento', [$idComparacao])->fetchAll();
            $this->recurso = $idComparacao;
            return ['id' => $idComparacao, 'politica' => $d->contexto->politica, 'avaliador' => $d->versaoAvaliador,
                'instante' => $r['criada'], 'validade' => $r['expira'], 'reproducao' => $d->valores,
                'motivos' => json_decode($r['motivos'], true, 8, JSON_THROW_ON_ERROR), 'exposicoes' => $vistos];
        }
        if ($acao === 'solicitacoes') {
            return ['itens' => $this->sql('SELECT id, tipo, criado FROM agb_direito WHERE respondido IS NULL
                AND conta<>? ORDER BY criado LIMIT 50', [$id])->fetchAll()];
        }
        $this->exigir($acao === 'responder');
        $protocolo = $this->campo($dados, 'id');
        $this->exigir($this->sql('UPDATE agb_direito SET justificativa=?,resposta=?,responsavel=?,respondido=UTC_TIMESTAMP()
            WHERE id=? AND conta<>? AND respondido IS NULL', [$this->campo($dados, 'justificativa', 500),
                $this->campo($dados, 'resposta', 1000), $id, $protocolo, $id])->rowCount() === 1);
        $this->recurso = "direito:$protocolo";
        return [];
    }
}
