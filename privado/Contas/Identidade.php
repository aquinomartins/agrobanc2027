<?php
declare(strict_types=1);

namespace Agrobanc\Contas;

use Agrobanc\Http\Falha;

trait Identidade
{
    private const CUSTO = ['memory_cost' => 32768, 'time_cost' => 3, 'threads' => 1];

    private function identificar(string $acao): void
    {
        $anterior = isset($_SESSION['conta']);
        if ($anterior) {
            $p = $this->sql('SELECT c.*,(d.lembranca IS NULL) AS iniciar_lembranca FROM agb_conta c JOIN agb_dispositivo d ON c.id=d.conta
                WHERE c.ativa=1 AND c.id=? AND d.id=? AND d.resumo=? AND c.geracao=d.geracao
                AND d.revogado IS NULL AND d.visto>UTC_TIMESTAMP()-INTERVAL 30 MINUTE
                AND d.criado>UTC_TIMESTAMP()-INTERVAL 12 HOUR FOR UPDATE',
                [$_SESSION['conta'], $_SESSION['dispositivo'], hash('sha256',session_id(),true)])->fetch();
            if ($p) {
                $dispositivo = $_SESSION['dispositivo'];
                $this->sql('UPDATE agb_dispositivo SET visto=UTC_TIMESTAMP() WHERE id=?',[$dispositivo]);
                if ($p['iniciar_lembranca']) {
                    $this->lembrarDispositivo($dispositivo);
                } else {
                    $this->atualizarLembranca($dispositivo);
                }
                unset($p['iniciar_lembranca']);
                $this->pessoa = $p;
                return;
            }
        }
        if (!in_array($acao,['entrar','cadastro','confirmar','recuperar','redefinir'],true)) {
            $this->pessoa = $this->restaurarDispositivo();
        }
        if ($anterior && !$this->pessoa) {
            $this->limparSessao();
            $this->exigir(in_array($acao,['estado','estadoAtendimento','colecao'],true),401,'sessao');
        }
    }

    private function limparSessao(): void
    {
        $this->exigir(session_regenerate_id(true), 503, 'sessao');
        $_SESSION = ['csrf' => bin2hex(random_bytes(32))];
    }

    private function iniciar(array $p, string $metodo): array
    {
        $this->limparSessao();
        $id = bin2hex(random_bytes(16));
        $this->sql('INSERT INTO agb_dispositivo (id,conta,resumo,geracao,criado,visto)
            VALUES (?,?,?,?,UTC_TIMESTAMP(),UTC_TIMESTAMP())',
            [$id, $p['id'], hash('sha256', session_id(), true), $p['geracao']]);
        $_SESSION += ['dispositivo' => $id, 'conta' => $p['id'], 'espaco' => 'comprador'];
        $this->pessoa = $p;
        $this->papel = 'comprador';
        $this->recurso = 'dispositivo:' . $id;
        $this->lembrarDispositivo($id);
        return ['metodo' => $metodo];
    }

    private function renovar(): void
    {
        unset($_SESSION['desafio']);
        $this->exigir(session_regenerate_id(true), 503, 'sessao');
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $this->sql('UPDATE agb_dispositivo SET resumo=? WHERE id=?',
            [hash('sha256', session_id(), true), $_SESSION['dispositivo']]);
    }

    private function enviarCodigo(string $acao, string $email): array
    {
        $codigo = bin2hex(random_bytes(32));
        $p = $this->sql('SELECT ativa FROM agb_conta WHERE email=? FOR UPDATE', [$email])->fetchColumn();
        $valido = $acao === 'cadastro' ? $p === false : $p === 1;
        if ($valido) {
            $this->sql('DELETE FROM agb_codigo WHERE email=? AND finalidade=?', [$email, $acao]);
            $this->sql('INSERT INTO agb_codigo VALUES (?,?,?,UTC_TIMESTAMP()+INTERVAL 15 MINUTE)',
                [hash('sha256', $codigo, true), $email, $acao]);
        }
        // Uma resposta de mesmo formato e um envio limitado por contato, sem expor a existência da conta ao solicitante.
        $passo = $acao === 'cadastro' ? 'confirmar' : 'redefinir';
        $link = "https://{$this->cfg['dominio']}/conta.php#$passo/$codigo";
        $texto = $acao === 'cadastro' ? 'Conclua seu cadastro' : 'Redefina sua senha';
        $this->mensagem = [$email, ($valido ? "$texto em até 15 minutos.\n$link"
            : 'Não há uma ação disponível para este endereço. Confira se precisa entrar ou criar uma conta.')
            . "\nSe você não pediu esta mensagem, ignore-a. Nunca compartilhe o link."];
        return [];
    }

    private function confirmar(string $acao, array $dados): array
    {
        $senha = $this->campo($dados, 'senha', 128);
        $this->exigir(preg_match('/\A.{12,128}\z/u', $senha) === 1, 422, 'senha');
        $codigo = $this->campo($dados, 'codigo', 64);
        $novo = $acao === 'confirmar';
        $email = $this->sql('SELECT email FROM agb_codigo WHERE resumo=? AND finalidade=?
            AND expira>UTC_TIMESTAMP() FOR UPDATE', [hash('sha256', $codigo, true), $novo ? 'cadastro' : 'recuperar'])->fetchColumn();
        $this->exigir(is_string($email), 410, 'codigo');
        $hash = password_hash($senha, PASSWORD_ARGON2ID, self::CUSTO);
        if ($novo) {
            $nome = $this->campo($dados, 'nome', 80);
            $id = bin2hex(random_bytes(16));
            $this->sql('INSERT INTO agb_conta (id,email,nome,senha) VALUES (?,?,?,?)', [$id, $email, $nome, $hash]);
        } else {
            $id = $this->sql('SELECT id FROM agb_conta WHERE ativa=1 AND email=? FOR UPDATE', [$email])->fetchColumn();
            $this->exigir(is_string($id), 410, 'codigo');
            $this->sql('UPDATE agb_conta SET senha=?,geracao=geracao+1 WHERE id=?', [$hash, $id]);
            $this->sql('UPDATE agb_dispositivo SET revogado=UTC_TIMESTAMP() WHERE conta=? AND revogado IS NULL', [$id]);
            $this->sql('UPDATE agb_chave SET revogada=UTC_TIMESTAMP() WHERE conta=? AND revogada IS NULL', [$id]);
            $this->mensagem = [$email, 'Senha redefinida. Sessões encerradas e chaves revogadas. Se não reconhece, contate o responsável.'];
        }
        $this->recurso = "conta:$id";
        $this->sql('DELETE FROM agb_codigo WHERE email=?', [$email]);
        if ($novo) {
            $pessoa = $this->sql('SELECT * FROM agb_conta WHERE id=?',[$id])->fetch();
            $this->bancaPropria($pessoa);
            return $this->iniciar($pessoa,'cadastro');
        }
        $this->cookieDispositivo = ['',time()-3600];
        $this->limparSessao();
        return [];
    }

    private function entrar(string $email, array $dados): array
    {
        $senha = $this->campo($dados, 'senha', 128);
        $p = $this->sql('SELECT * FROM agb_conta WHERE email=? AND ativa=1 FOR UPDATE', [$email])->fetch();
        if (!$p) {
            password_hash($senha, PASSWORD_ARGON2ID, self::CUSTO);
            throw new Falha(401, 'credenciais', 'Credenciais inválidas.');
        }
        $this->exigir(password_verify($senha, $p['senha']), 401, 'credenciais');
        if (password_needs_rehash($p['senha'], PASSWORD_ARGON2ID, self::CUSTO)) {
            $this->sql('UPDATE agb_conta SET senha=? WHERE id=?', [password_hash($senha, PASSWORD_ARGON2ID, self::CUSTO), $p['id']]);
        }
        return $this->iniciar($p, 'senha');
    }

    private function reautenticar(array $dados): void
    {
        $this->exigir(password_verify($this->campo($dados, 'senha', 128), $this->pessoa['senha']), 403, 'credenciais');
    }

    private function sair(): array
    {
        $this->sql('UPDATE agb_dispositivo SET revogado=UTC_TIMESTAMP() WHERE id=?', [$_SESSION['dispositivo']]);
        $this->cookieDispositivo = ['',time()-3600];
        $this->limparSessao();
        return [];
    }

    private function revogar(array $dados): array
    {
        $this->reautenticar($dados);
        $id = $this->campo($dados, 'id');
        $this->exigir($id !== $_SESSION['dispositivo'] && $this->sql('UPDATE agb_dispositivo SET revogado=UTC_TIMESTAMP()
            WHERE id=? AND conta=? AND revogado IS NULL', [$id, $this->pessoa['id']])->rowCount() === 1);
        $this->recurso = "dispositivo:$id";
        return [];
    }

    private function estado(): array
    {
        $base = ['chavesAtivas' => $this->cfg['chaves'] === true];
        if (!$this->pessoa) {
            return $base;
        }
        $id = $this->pessoa['id'];
        $propria = $this->bancaPropria($this->pessoa);
        $bancas = $this->sql('SELECT HEX(b.id) AS id, b.nome, m.papel FROM agb_membro m JOIN agb_banca b ON b.id=m.banca
            WHERE m.conta=? AND m.ativo=1 ORDER BY b.nome', [$id])->fetchAll();
        $operador = $this->operador();
        $espaco = $_SESSION['espaco'];
        if (($espaco === 'administracao' && !$this->elevado($operador))
            || ($espaco === 'vendedor' && !in_array($_SESSION['banca'], array_column($bancas, 'id'), true))) {
            $_SESSION['espaco'] = $espaco = 'comprador';
            unset($_SESSION['banca'], $_SESSION['admin']);
        }
        return $base + [
            'nome' => $this->pessoa['nome'], 'email' => $this->pessoa['email'], 'espaco' => $espaco,
            'bancas' => $bancas, 'bancaPropria' => $propria, 'regioes' => $this->sql('SELECT HEX(id) AS id, nome FROM agb_regiao WHERE ativa=1
                ORDER BY nome LIMIT 100')->fetchAll(), 'banca' => $_SESSION['banca'] ?? null, 'operador' => (bool)$operador,
            'funcao' => $espaco === 'administracao' ? $operador['papel'] : null,
            'dispositivos' => $this->sql('SELECT id, criado, visto, id=? AS atual FROM agb_dispositivo WHERE conta=?
                AND revogado IS NULL AND geracao=? AND (lembrar_ate>UTC_TIMESTAMP()
                OR (criado>UTC_TIMESTAMP()-INTERVAL 12 HOUR AND visto>UTC_TIMESTAMP()-INTERVAL 30 MINUTE))
                ORDER BY visto DESC', [$_SESSION['dispositivo'], $id, $this->pessoa['geracao']])->fetchAll(),
            'chaves' => $this->sql('SELECT id,nome,uso FROM agb_chave WHERE conta=? AND revogada IS NULL', [$id])->fetchAll(),
            'direitos' => $this->sql('SELECT id,tipo,criado,resposta FROM agb_direito WHERE conta=? ORDER BY criado DESC LIMIT 20',
                [$id])->fetchAll(),
        ];
    }
}
