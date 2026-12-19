<?php
declare(strict_types=1);

namespace Agrobanc\Contas;

use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;
use PDO;
use PDOStatement;
use Throwable;

require_once __DIR__ . '/Identidade.php';
require_once __DIR__ . '/Dispositivo.php';
require_once __DIR__ . '/Colecao.php';
require_once __DIR__ . '/Chaves.php';
require_once __DIR__ . '/Permissoes.php';
require_once __DIR__ . '/../Catalogo/Modulo.php';
require_once __DIR__ . '/../Atendimento/Modulo.php';
require_once __DIR__ . '/../Pedidos/Modulo.php';
require_once __DIR__ . '/../Suporte/Modulo.php';
require_once __DIR__ . '/../Avisos/Modulo.php';
require_once __DIR__ . '/../Mecanismos/Modulo.php';

final class Servico
{
    use Colecao, Identidade, Dispositivo, Chaves, Permissoes, \Agrobanc\Catalogo\Modulo, \Agrobanc\Atendimento\Modulo, \Agrobanc\Pedidos\Modulo, \Agrobanc\Suporte\Modulo, \Agrobanc\Avisos\Modulo, \Agrobanc\Mecanismos\Modulo;

    private ?array $pessoa = null;
    private string $papel = 'visitante';
    private string $recurso = 'conta';
    private ?array $mensagem = null;

    public function __construct(private PDO $db, private array $cfg, private string $ref) {}

    private function sql(string $sql, array $valores = []): PDOStatement
    {
        $q = $this->db->prepare($sql);
        $q->execute($valores);
        return $q;
    }

    private function exigir(bool $ok, int $status = 403, string $codigo = 'negado'): void
    {
        if (!$ok) {
            throw new Falha($status, $codigo, 'Operação não autorizada.');
        }
    }

    private function campo(array $dados, string $chave, int $limite = 32): string
    {
        $v = $dados[$chave] ?? null;
        $this->exigir(is_string($v) && !preg_match('/[\x00-\x1F\x7F]/', $v)
            && preg_match('/\A.{1,' . $limite . '}\z/u', $v) === 1 && trim($v) !== '', 422, 'campos');
        return $chave === 'senha' ? $v : trim($v);
    }

    private function auditar(string $acao, string $motivo): void
    {
        $this->sql('INSERT INTO agb_evento_acesso (requisicao, ator, papel, acao, recurso, motivo)
            VALUES (?, ?, ?, ?, ?, ?)', [$this->ref, $this->pessoa['id'] ?? null, $this->papel, $acao, $this->recurso, $motivo]);
    }

    private function limitar(string $chave, int $max): void
    {
        $id = hash_hmac('sha256', $chave, $this->cfg['segredo'], true);
        $janela = intdiv(time(), 900);
        $this->sql('INSERT INTO agb_limite VALUES (?, ?, 1) ON DUPLICATE KEY UPDATE tentativas=tentativas+1', [$id, $janela]);
        $tentativas = $this->sql('SELECT tentativas FROM agb_limite WHERE referencia=? AND janela=?', [$id, $janela])->fetchColumn();
        $this->exigir($tentativas <= $max, 429, 'limite');
    }

    private function permitir(string $operacao, string $papel, string $recurso, string $vinculo = '', bool $segundoFator = false): void
    {
        $this->recurso = $recurso;
        $this->exigir($this->pessoa !== null, 401, 'sessao');
        $ator = $this->pessoa['id'];
        $geracao = $this->pessoa['geracao'];
        $fatos = compact('ator', 'geracao', 'papel', 'operacao', 'recurso', 'vinculo', 'segundoFator') + ['ativo' => true];
        $motor = new Motor([new Politica($recurso, 0, 253402300799, 0, 0)]);
        $decisao = $motor->pedir(Tipo::Acesso, $ator, $recurso, $geracao, new DateTimeImmutable(), $fatos);
        $this->exigir($decisao->permitida);
        $this->papel = $papel;
    }

    public function executar(string $acao, array $dados): array
    {
        for ($tentativa = 0; ; $tentativa++) {
            try {
                return $this->executarAcao($acao,$dados);
            } catch (\PDOException $erro) {
                if (!in_array($acao,['pedidoConfirmar','pedidoTransicao','casoAbrir','casoRegistrar','loteConferir','estoque','avisoLer','alertaSalvar','alertaEstado','regiaoPreferida','avisosProcessar','publicarProduto','produtoEditar','produtoExcluir'],true) || $tentativa >= 1 || !in_array($erro->errorInfo[1] ?? 0, [1205,1213], true)) {
                    throw $erro;
                }
                usleep(random_int(15000,45000));
            }
        }
    }

    private function executarAcao(string $acao, array $dados): array
    {
        $operacoes = ['estadoAtendimento', 'colecao', 'favorito', 'seguir', 'estatistica', 'estado', 'cadastro', 'recuperar', 'confirmar', 'redefinir', 'entrar', 'sair',
            'revogar', 'perfil', 'banca', 'renomear', 'solicitar', 'operadores', 'retirar', 'auditoria',
            'solicitacoes', 'responder', 'comparacaoAuditar', 'opcoes', 'provar', 'remover', 'nome', ...self::LOJA, ...self::MODERACAO, ...self::ATENDIMENTO, ...self::PEDIDOS, ...self::SUPORTE, ...self::AVISOS, ...self::MECANISMOS];
        $this->exigir(in_array($acao, $operacoes, true), 400, 'acao');
        try {
            // Contadores independentes da transação de negócio, inclusive em recusas.
            $ip = $_SERVER['REMOTE_ADDR'] ?? 'local';
            if ($acao === 'mensagens') {
                $this->limitar("mensagens|ip|$ip", 900);
                $this->limitar('mensagens|sessao|' . session_id(), 120);
            } else {
                $this->limitar("geral|$ip", 300);
            }
            if (in_array($acao, ['cadastro', 'recuperar', 'entrar'], true)) {
                $email = strtolower($this->campo($dados, 'email', 254));
                $this->exigir(filter_var($email, FILTER_VALIDATE_EMAIL) !== false, 422, 'campos');
                $this->limitar("$acao|ip|$ip", $acao === 'entrar' ? 35 : 12);
                $this->limitar("$acao|email|$email", $acao === 'entrar' ? 8 : 3);
            }
            if (isset($dados['senha']) || in_array($acao, ['opcoes', 'provar'], true)) {
                $this->limitar("prova|$ip", 60);
                if (isset($_SESSION['conta'])) {
                    $this->limitar('reauth|' . $_SESSION['conta'], 20);
                }
            }
            if (in_array($acao,['foto','publicarProduto'],true)) {
                $this->limitar('foto|' . ($_SESSION['conta'] ?? $ip), 20);
            }
            $this->db->beginTransaction();
            $this->identificar($acao);
            $id = $this->pessoa['id'] ?? '';
            $visitante = ['cadastro', 'recuperar', 'entrar', 'confirmar', 'redefinir'];
            if (in_array($acao, $visitante, true)) {
                $this->exigir($this->pessoa === null);
            } elseif ($id !== '') {
                $this->permitir('perfil', 'comprador', "conta:$id");
            } elseif (!in_array($acao, ['estado', 'estadoAtendimento', 'colecao', 'opcoes', 'provar', 'cotacaoCalcular'], true)) {
                throw new Falha(401, 'sessao', 'Entre novamente.');
            }
            $resposta = match ($acao) {
                'estado' => $this->estado(),
                'estadoAtendimento' => ['autenticada' => $this->pessoa !== null],
                'colecao' => $this->colecao(),
                'favorito','seguir','estatistica' => $this->interagir($acao, $dados),
                'cadastro', 'recuperar' => $this->enviarCodigo($acao, $email),
                'confirmar', 'redefinir' => $this->confirmar($acao, $dados),
                'entrar' => $this->entrar($email, $dados),
                'sair' => $this->sair(),
                'revogar' => $this->revogar($dados),
                'opcoes', 'provar', 'remover' => $this->chaves($acao, $dados),
                default => match (true) {
                    in_array($acao, [...self::LOJA, ...self::MODERACAO], true) => $this->operarCatalogo($acao,$dados),
                    in_array($acao, self::ATENDIMENTO, true) => $this->operarAtendimento($acao,$dados),
                    in_array($acao, self::PEDIDOS, true) => $this->operarPedidos($acao,$dados),
                    in_array($acao, self::SUPORTE, true) => $this->operarSuporte($acao,$dados),
                    in_array($acao, self::AVISOS, true) => $this->operarAvisos($acao,$dados),
                    in_array($acao, self::MECANISMOS, true) => $this->operarMecanismo($acao,$dados),
                    default => $this->espacos($acao,$dados),
                },
            };
            if (!in_array($acao, ['estado','estadoAtendimento','colecao','mensagens','conversas','cotacaoCalcular','pedidoConsultar','pedidosListar','casosListar','avisosListar','alertasListar','agendaBanca','dadosPublicacao'], true)) {
                $this->auditar($acao, 'ok');
            }
            $this->db->commit();
        } catch (Throwable $erro) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            if ($erro instanceof \PDOException && ($erro->errorInfo[1] ?? 0) === 1062
                && in_array($acao, [...self::LOJA, ...self::MODERACAO], true)) {
                $erro = new Falha(409, 'duplicado', 'Registro já existe.');
            }
            if ($erro instanceof Falha && $erro->status !== 429) {
                $this->auditar($acao, $erro->codigo);
            } elseif ($erro instanceof \Agrobanc\Pedidos\RevisaoPedido) {
                $this->auditar($acao, 'alterado');
            }
            throw $erro;
        }
        session_write_close();
        if ($this->mensagem) {
            [$destino, $texto] = $this->mensagem;
            if (!mail($destino, 'Agrobanc - Conta', $texto, ['From' => $this->cfg['remetente'],
                'Content-Type' => 'text/plain; charset=UTF-8'])) {
                error_log("Agrobanc $this->ref entrega indisponível");
                if (in_array($acao, ['cadastro', 'recuperar'], true)) {
                    throw new Falha(503, 'envio', 'Envio indisponível.');
                }
            }
        }
        return $resposta;
    }
}
