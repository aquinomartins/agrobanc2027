<?php
declare(strict_types=1);

namespace Agrobanc\Contas;

use Agrobanc\Http\Falha;
use lbuchs\WebAuthn\WebAuthn;
use lbuchs\WebAuthn\Attestation\AuthenticatorData;
use PDOException;
use Throwable;

trait Chaves
{
    private function binario(array $dados, string $campo, int $max): string
    {
        $url = $dados[$campo] ?? null;
        $this->exigir(is_string($url) && preg_match('/^[A-Za-z0-9_-]+$/D', $url) === 1);
        $valor = base64_decode(strtr($url, '-_', '+/'), true);
        $this->exigir(is_string($valor) && strlen($valor) <= $max
            && rtrim(strtr(base64_encode($valor), '+/', '-_'), '=') === $url);
        return $valor;
    }

    private function chaves(string $acao, array $dados): array
    {
        $id = $this->pessoa['id'] ?? null;
        if ($acao === 'remover') {
            $this->reautenticar($dados);
            $chave = $this->campo($dados, 'id');
            $this->exigir($this->sql('UPDATE agb_chave SET revogada=UTC_TIMESTAMP()
                WHERE id=? AND conta=? AND revogada IS NULL', [$chave, $id])->rowCount() === 1);
            $this->recurso = "chave:$chave";
            $this->mensagem = [$this->pessoa['email'], 'Uma chave de acesso foi removida. Revise seus dispositivos.'];
            $this->sql('UPDATE agb_dispositivo SET revogado=UTC_TIMESTAMP() WHERE conta=? AND id<>? AND revogado IS NULL',
                [$id, $_SESSION['dispositivo']]);
            unset($_SESSION['admin']);
            $this->renovar();
            return [];
        }
        $this->exigir($this->cfg['chaves'] === true, 403, 'indisponivel');
        require_once __DIR__ . '/WebAuthn/WebAuthn.php';
        $w = new WebAuthn('Agrobanc', explode(':', $this->cfg['dominio'])[0], ['none'], true);
        if ($acao === 'opcoes') {
            unset($_SESSION['desafio']);
            $uso = $this->campo($dados, 'uso');
            $this->exigir($id ? in_array($uso, ['registrar', 'administrar'], true) : $uso === 'entrar');
            $nome = '';
            $versao = null;
            $permitidas = [];
            if ($id) {
                $this->reautenticar($dados);
                if ($uso === 'administrar') {
                    $op = $this->operador();
                    $this->exigir((bool)$op);
                    $permitidas = [$op['credencial']];
                    $versao = $op['versao'];
                } else {
                    $nome = $this->campo($dados, 'nome', 48);
                    $permitidas = $this->sql('SELECT credencial FROM agb_chave WHERE conta=? AND revogada IS NULL', [$id])
                        ->fetchAll(\PDO::FETCH_COLUMN);
                    $this->exigir(count($permitidas) < 10, 422, 'limiteChaves');
                }
            }
            $args = $uso === 'registrar'
                ? $w->getCreateArgs(hex2bin($id), $this->pessoa['email'], $this->pessoa['nome'], 60, true, true, null, $permitidas)
                : $w->getGetArgs($permitidas, 60, requireUserVerification: true);
            unset($args->publicKey->extensions);
            $_SESSION['desafio'] = compact('uso', 'id', 'nome', 'versao') + [
                'bytes' => $w->getChallenge()->getBinaryString(), 'ate' => time() + 90,
            ];
            return ['opcoes' => $args->publicKey];
        }
        $desafio = $_SESSION['desafio'] ?? null;
        unset($_SESSION['desafio']);
        try {
            $this->exigir($desafio && $desafio['ate'] > time() && $desafio['id'] === $id && $desafio['uso'] === ($dados['uso'] ?? null));
            $client = $this->binario($dados, 'cliente', 4096);
            $origem = json_decode($client, true, 8, JSON_THROW_ON_ERROR);
            $this->exigir(($origem['origin'] ?? '') === 'https://' . $this->cfg['dominio']
                && ($origem['crossOrigin'] ?? false) === false && !isset($origem['topOrigin'])
                && hash_equals($desafio['bytes'], $this->binario($origem, 'challenge', 64)));
            $credencial = $this->binario($dados, 'credencial', 1023);
            if ($desafio['uso'] === 'registrar') {
                $prova = $w->processCreate($client, $this->binario($dados, 'atestado', 8192), $desafio['bytes'], true, true);
                $this->exigir($prova->credentialId === $credencial && (!$prova->isBackedUp || $prova->isBackupEligible));
                $chave = bin2hex(random_bytes(16));
                $this->sql('INSERT INTO agb_chave (id,conta,credencial,publica,contador,sincronizavel,nome) VALUES (?,?,?,?,?,?,?)',
                    [$chave, $id, $credencial, $prova->credentialPublicKey, $prova->signatureCounter ?? 0,
                    (int)$prova->isBackupEligible, $desafio['nome']]);
                $this->recurso = "chave:$chave";
                $this->mensagem = [$this->pessoa['email'], 'Uma nova chave de acesso foi registrada. Revise seus dispositivos.'];
                $this->renovar();
                return [];
            }
            $chave = $this->sql('SELECT k.*, c.ativa FROM agb_chave k JOIN agb_conta c ON c.id=k.conta
                WHERE k.credencial=? AND k.revogada IS NULL AND c.ativa=1 FOR UPDATE', [$credencial])->fetch();
            $this->exigir((bool)$chave);
            if ($id === null || !empty($dados['titular'])) {
                $this->exigir($this->binario($dados, 'titular', 16) === hex2bin($chave['conta']));
            }
            $auth = $this->binario($dados, 'autenticador', 2048);
            $flags = new AuthenticatorData($auth);
            $this->exigir((bool)$flags->getIsBackupEligible() === (bool)$chave['sincronizavel']
                && (!$flags->getIsBackup() || $chave['sincronizavel']));
            $anterior = $chave['sincronizavel'] ? null : $chave['contador'];
            $this->exigir($w->processGet($client, $auth, $this->binario($dados, 'assinatura', 1024),
                $chave['publica'], $desafio['bytes'], $anterior, true, true));
            $this->sql('UPDATE agb_chave SET uso=UTC_TIMESTAMP(), contador=GREATEST(contador,?) WHERE id=?',
                [$w->getSignatureCounter() ?? 0, $chave['id']]);
            if ($id === null) {
                $p = $this->sql('SELECT * FROM agb_conta WHERE id=? AND ativa=1 FOR UPDATE', [$chave['conta']])->fetch();
                return $this->iniciar($p, 'chave');
            }
            $op = $this->operador();
            $this->exigir($op && $chave['conta'] === $id && $op['chave'] === $chave['id'] && $op['versao'] === $desafio['versao']);
            $this->renovar();
            $_SESSION['admin'] = ['chave' => $chave['id'], 'papel' => $op['papel'],
                'versao' => $op['versao'], 'ate' => time() + 300];
            $_SESSION['espaco'] = 'administracao';
            unset($_SESSION['banca']);
            $this->permitir('painel', $op['papel'], 'administracao', '', true);
            return [];
        } catch (PDOException $erro) {
            if (($erro->errorInfo[1] ?? 0) !== 1062) {
                throw $erro;
            }
            throw new Falha(403, 'chave', 'Chave indisponível.');
        } catch (Throwable) {
            throw new Falha(403, 'chave', 'Não foi possível verificar a chave.');
        }
    }
}
