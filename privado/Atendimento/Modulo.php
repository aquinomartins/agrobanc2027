<?php
declare(strict_types=1);

namespace Agrobanc\Atendimento;

use Agrobanc\Feira\Catalogo;
use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;

require_once __DIR__ . '/Cotacao.php';
require_once __DIR__ . '/../Feira/Catalogo.php';

trait Modulo
{
    private const ATENDIMENTO = ['conversaAbrir', 'conversas', 'mensagens', 'mensagemEnviar', 'cotacaoCalcular'];

    private const CANAL = 'SELECT HEX(c.id) AS id, c.numero, HEX(c.oferta) AS oferta, c.comprador, c.ultima,
        HEX(b.id) AS banca, b.nome AS vendedor, COALESCE(oc.nome,p.nome) AS produto, cp.nome AS cliente,
        (bp.estado=\'habilitada\' AND r.ativa=1) AS atendendo
        FROM agb_conversa c JOIN agb_oferta o ON o.id=c.oferta JOIN agb_banca b ON b.id=o.banca_id
        JOIN agb_lote l ON l.id=o.lote_id JOIN agb_produto p ON p.id=l.produto_id
        JOIN agb_publicacao u ON u.oferta_id=o.id
        LEFT JOIN agb_oferta_catalogo oc ON oc.oferta=o.id AND oc.revisao=u.revisao
        JOIN agb_conta cp ON cp.id=c.comprador
        LEFT JOIN agb_banca_perfil bp ON bp.banca=b.id LEFT JOIN agb_regiao r ON r.id=bp.regiao';

    private function idAtendimento(array $dados, string $campo): string
    {
        $id = $dados[$campo] ?? '';
        $this->exigir(is_string($id) && preg_match('/^[a-fA-F0-9]{32}$/D', $id), 422, 'campos');
        return strtoupper($id);
    }

    private function autorizarBanca(string $banca): void
    {
        $this->recurso = "banca:$banca";
        $papel = $this->sql('SELECT papel FROM agb_membro WHERE conta=? AND banca=UNHEX(?) AND ativo=1 FOR SHARE',
            [$this->pessoa['id'], $banca])->fetchColumn();
        $this->permitir('consultar', $papel ?: '', $this->recurso, $papel ? $banca : '');
        $this->exigir(($_SESSION['espaco'] ?? '') === 'vendedor' && ($_SESSION['banca'] ?? '') === $banca);
    }

    private function decidirConversa(string $operacao, string $recurso, string $lado, array $fatos = []): string
    {
        $this->recurso = $recurso;
        $titular = $this->pessoa['id'];
        $motor = new Motor([new Politica($recurso, 0, 253402300799, 0, 0)]);
        $d = $motor->pedir(Tipo::Interacao, $titular, $recurso, $this->pessoa['geracao'], new DateTimeImmutable(),
            compact('operacao', 'titular', 'lado') + ['autorizada' => true] + $fatos);
        $this->exigir($d->permitida);
        return $d->id;
    }

    private static function projetarCanal(array $canal): array
    {
        $publico = array_intersect_key($canal, array_flip(['id','oferta','banca','vendedor','produto','cliente']));
        $publico['atendendo'] = (bool)$canal['atendendo'];
        return $publico;
    }

    private function operarAtendimento(string $acao, array $dados): array
    {
        if ($acao === 'cotacaoCalcular') {
            return (new Cotacao($this->db))->calcular($this->idAtendimento($dados, 'oferta'), $dados, $this->pessoa['id'] ?? 'publico');
        }
        $conta = $this->pessoa['id'];
        $banca = isset($dados['banca']) ? $this->idAtendimento($dados, 'banca') : null;
        $lado = $banca ? 'banca' : 'comprador';
        if ($banca) {
            $this->autorizarBanca($banca);
        }
        if ($acao === 'conversaAbrir') {
            $this->exigir($lado === 'comprador', 422, 'campos');
            $oferta = $this->idAtendimento($dados, 'oferta');
            $this->recurso = "oferta:$oferta";
            $id = $this->sql('SELECT HEX(id) FROM agb_conversa WHERE comprador=? AND oferta=UNHEX(?)', [$conta, $oferta])->fetchColumn();
            if (!$id) {
                $atual = (new Catalogo($this->db))->atuais([$oferta], true);
                $this->exigir(isset($atual[$oferta]), 404, 'ofertaIndisponivel');
                $this->decidirConversa($acao, $this->recurso, $lado);
                $id = strtoupper(bin2hex(random_bytes(16)));
                // A transação de identidade já serializa as operações da mesma conta.
                $this->sql('INSERT INTO agb_conversa (id,comprador,oferta) VALUES (UNHEX(?),?,UNHEX(?))',
                    [$id, $conta, $oferta]);
            }
            return ['id' => $id];
        }
        if ($acao === 'conversas') {
            $antes = $dados['antes'] ?? PHP_INT_MAX;
            $this->exigir(is_int($antes) && $antes > 0, 422, 'campos');
            $where = $banca ? 'o.banca_id=UNHEX(?) AND c.ultima>0' : 'c.comprador=?';
            $linhas = $this->sql(self::CANAL . " WHERE $where AND c.numero<? ORDER BY c.numero DESC LIMIT 31",
                [$banca ?? $conta, $antes])->fetchAll();
            $visiveis = array_slice($linhas, 0, 30);
            return ['conversas' => array_map(self::projetarCanal(...), $visiveis),
                'antes' => count($linhas) > 30 ? end($visiveis)['numero'] : null];
        }
        $id = $this->idAtendimento($dados, 'id');
        $this->recurso = "conversa:$id";
        $where = $banca ? 'o.banca_id=UNHEX(?) AND c.ultima>0' : 'c.comprador=?';
        $trava = $acao === 'mensagemEnviar' ? ' FOR UPDATE OF c' : '';
        $canal = $this->sql(self::CANAL . " WHERE c.id=UNHEX(?) AND $where" . $trava, [$id, $banca ?? $conta])->fetch();
        $this->exigir((bool)$canal, 404, 'conversaIndisponivel');
        // O acesso ao canal decorre do seu comprador ou de vínculo de banca relido por D01.
        if ($acao === 'mensagemEnviar') {
            return $this->enviarMensagem($canal, $lado, $dados);
        }
        $this->decidirConversa($acao, $this->recurso, $lado);
        $depois = $dados['depois'] ?? null;
        $antes = $dados['antes'] ?? null;
        $this->exigir(($depois === null || (is_int($depois) && $depois >= 0 && $antes === null))
            && ($antes === null || (is_int($antes) && $antes > 0)), 422, 'campos');
        $filtro = $depois !== null ? 'numero>? ORDER BY numero' : 'numero<? ORDER BY numero DESC';
        $linhas = $this->sql("SELECT numero,lado,nome,texto,enviada FROM agb_mensagem
            WHERE conversa=UNHEX(?) AND $filtro LIMIT 31", [$id, $depois ?? $antes ?? PHP_INT_MAX])->fetchAll();
        $pagina = array_slice($linhas, 0, 30);
        return ['canal' => self::projetarCanal($canal), 'mensagens' => $depois !== null ? $pagina : array_reverse($pagina),
            'mais' => count($linhas) > 30];
    }

    private function enviarMensagem(array $canal, string $lado, array $dados): array
    {
        $id = $canal['id'];
        $conta = $this->pessoa['id'];
        $chave = $this->idAtendimento($dados, 'chave');
        $texto = $dados['texto'] ?? null;
        $this->exigir(is_string($texto) && preg_match('/\A[\s\S]{1,2000}\z/u', $texto)
            && !preg_match('/\p{Cc}/u', str_replace(["\r","\n","\t"], '', $texto)), 422, 'campos');
        $texto = trim(str_replace(["\r\n","\r"], "\n", $texto));
        $this->exigir($texto !== '', 422, 'campos');
        $gravada = $this->sql('SELECT numero,lado,nome,texto,enviada FROM agb_mensagem
            WHERE conversa=UNHEX(?) AND autor=? AND chave=UNHEX(?) FOR SHARE', [$id,$conta,$chave])->fetch();
        if ($gravada) {
            $this->exigir($gravada['texto'] === $texto && $gravada['lado'] === $lado, 409, 'chaveUsada');
            return ['mensagem' => $gravada];
        }
        $habilitada = $this->sql("SELECT 1 FROM agb_banca_perfil p JOIN agb_regiao r ON r.id=p.regiao
            WHERE p.banca=UNHEX(?) AND p.estado='habilitada' AND r.ativa=1 FOR SHARE", [$canal['banca']])->fetchColumn();
        $this->exigir((bool)$habilitada, 409, 'atendimentoPausado');
        $numero = $canal['ultima'] + 1;
        $decisao = $this->decidirConversa('mensagemEnviar', "conversa:$id", $lado, compact('chave','numero'));
        $nome = $this->pessoa['nome'];
        $this->sql('INSERT INTO agb_mensagem (conversa,numero,autor,lado,nome,texto,chave,decisao)
            VALUES (UNHEX(?),?,?,?,?,?,UNHEX(?),UNHEX(?))', [$id,$numero,$conta,$lado,$nome,$texto,$chave,$decisao]);
        $this->sql('UPDATE agb_conversa SET ultima=? WHERE id=UNHEX(?)', [$numero,$id]);
        return ['mensagem' => $this->sql('SELECT numero,lado,nome,texto,enviada FROM agb_mensagem
            WHERE conversa=UNHEX(?) AND numero=?', [$id,$numero])->fetch()];
    }
}
