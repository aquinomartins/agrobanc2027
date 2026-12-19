<?php
declare(strict_types=1);

namespace Agrobanc\Feira;

use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\{Decisao, Motor, Politica, Precos, Tipo};
use DateTimeImmutable;
use PDO;
use PDOException;

final readonly class Comparacoes
{
    use Descoberta;

    private Motor $motor;
    private Catalogo $catalogo;

    public function __construct(private PDO $db)
    {
        $this->motor = new Motor([new Politica('feira', 0, 253402300799, 500, 0)]);
        $this->catalogo = new Catalogo($db);
    }

    private static function fatos(array $linha, int $demanda, string $modalidade, bool $porCategoria = true): array
    {
        $fatos = Catalogo::fatos($linha, $demanda) + array_intersect_key($linha,
            array_flip(['regiao_id', 'acucar', 'modalidade', 'limite', 'lote']));
        $fatos['variedade'] = $linha['variedade_grupo'];
        $fatos['limite'] = (int)$fatos['limite'];
        $fatos['publicavel'] = true; // A consulta já verificou publicação, aprovação, região ativa e capa.
        $fatos['encargos'] = $modalidade === 'entrega' ? null : 0;
        if ($porCategoria && $linha['categoria_id']) {
            $fatos['categoria_id'] = $linha['categoria_id'];
        }
        return $fatos;
    }

    private static function item(array $linha, array $calculo): array
    {
        return array_intersect_key($linha, array_flip(['id', 'banca', 'produto', 'vendedor', 'nome', 'unidade',
            'conteudo', 'preco', 'revisao', 'regiao_id', 'regiao', 'categoria_id', 'categoria', 'variedade', 'embalagem', 'acucar', 'ponto',
            'modalidade', 'ate', 'limite', 'retirada', 'minimo', 'recado', 'capa', 'segunda', 'publicada'])) + $calculo;
    }

    public function categorias(): array
    {
        return $this->catalogo->categorias();
    }

    public function regioes(): array
    {
        return $this->catalogo->regioes();
    }

    public function compararOferta(string $fixa, string $sessao): ?array
    {
        $instante = new DateTimeImmutable('@' . (intdiv(time(),30)*30));
        $linhas = array_column($this->catalogo->semelhantes($fixa),null,'id');
        if (!isset($linhas[$fixa]) || count($linhas)<2) {
            return null;
        }
        $ofertas = array_values(array_map(static fn(array $o) => self::fatos($o,1,'retirada'),$linhas));
        $contexto = hash_hmac('sha256','oferta:' . $fixa,$sessao);
        $fatos = compact('fixa','contexto','ofertas') + ['modo'=>'preco','motivos'=>[]];
        $d = $this->motor->pedir(Tipo::Ordenacao,'publico','feira',1,$instante,$fatos,false,$sessao);
        if (count($d->valores['ordem']) !== 2) {
            return null;
        }
        $this->guardar($d,$fatos,$sessao,[]);
        return $this->iniciarPar($d,$fatos,$linhas,$sessao);
    }

    public function buscar(array $filtros, string $sessao): array
    {
        $grupos = $this->catalogo->grupos($filtros);
        $agora = new DateTimeImmutable();
        $instante = new DateTimeImmutable('@' . (intdiv($agora->getTimestamp(), 30) * 30));
        $restricoes = array_intersect_key($filtros, array_flip(['regiao', 'variedade', 'dia', 'unidade',
            'semAcucar', 'modalidade', 'precoMax']));
        $modo = $filtros['modo'];
        $pares = $pendentes = $conjuntos = [];
        foreach (array_slice($grupos, 0, 6, true) as $grupo => $linhas) {
            $ofertas = $porId = $motivos = [];
            foreach ($linhas as $linha) {
                $oferta = self::fatos($linha, $filtros['demanda'], $filtros['modalidade']);
                $verificacao = $this->motor->pedir(Tipo::Elegibilidade, 'publico', 'feira', $oferta['revisao'],
                    $agora, compact('oferta', 'restricoes'));
                $id = $oferta['id'];
                if ($verificacao->permitida) {
                    $ofertas[] = $oferta;
                    $porId[$id] = $linha;
                } else {
                    $motivos[$id] = ['revisao' => $oferta['revisao'], 'motivo' => $verificacao->motivo];
                    if ($verificacao->motivo === 'frete_a_combinar') {
                        $preco = $this->motor->pedir(Tipo::Preco, 'publico', 'feira', $oferta['revisao'], $agora, $oferta);
                        $pendentes[] = self::item($linha, $preco->valores);
                    }
                }
            }
            $fatos = compact('modo', 'ofertas', 'grupo', 'motivos') + ['demanda' => $filtros['demanda']];
            $fatos['contexto'] = hash_hmac('sha256', json_encode([$grupo, $filtros['busca']], JSON_THROW_ON_ERROR), $sessao);
            $decisao = $this->motor->pedir(Tipo::Ordenacao, 'publico', 'feira', 1, $instante, $fatos, false, $sessao);
            $this->guardar($decisao, $fatos, $sessao, $motivos);
            if ($decisao->valores['ordem']) {
                $par = $this->iniciarPar($decisao, $fatos, $porId, $sessao);
                $pares[] = $par;
                $conjuntos[] = $par['id'];
            } else {
                $conjuntos[] = $decisao->id;
            }
        }
        try {
            $this->catalogo->contarBusca($filtros,$agora->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('Y-m-d'));
        } catch (PDOException $erro) {
            error_log('Agrobanc abastecimento ' . (int)($erro->errorInfo[1] ?? 0));
        }
        return compact('pares', 'pendentes', 'conjuntos') + ['mais' => count($grupos) > 6];
    }

    private function guardar(Decisao $d, array $fatos, string $sessao, array $motivos): void
    {
        $agora = $d->contexto->instante->getTimestamp();
        $validade = $d->validade->getTimestamp();
        $ordem = $d->valores['ordem'];
        foreach ($fatos['ofertas'] as $o) {
            if (in_array($o['id'], $ordem, true)) {
                $validade = min($validade, $o['limite'], $o['retirada']);
            }
        }
        try {
            $q = $this->db->prepare('INSERT INTO agb_comparacao VALUES (UNHEX(?), UNHEX(?), ?, ?, ?, ?)');
            $q->execute([$d->id, $sessao, $this->motor->memoria($d, $fatos), json_encode($motivos, JSON_THROW_ON_ERROR),
                gmdate('Y-m-d H:i:s', $agora), gmdate('Y-m-d H:i:s', $validade)]);
        } catch (PDOException $erro) {
            if (($erro->errorInfo[1] ?? 0) !== 1062) {
                throw $erro;
            }
        }
    }

    private static function projetar(Decisao $d, array $linhas, ?string $contexto, array $fatos = []): array
    {
        $v = $d->valores;
        $itens = array_map(static fn($id) => self::item($linhas[$id], $v['calculos'][$id]), $v['ordem']);
        $fixa = $fatos['fixa'] ?? null;
        $trocas = [];
        if (count($itens) === 2) {
            $par = array_map(static fn(string $id) => $linhas[$id], $v['ordem']);
            foreach ($itens as $lado => $oferta) {
                if ($fixa !== $oferta['id'] && Precos::alternativas($fatos['ofertas'], $par, $lado)) {
                    $trocas[] = $lado + 1;
                }
            }
        }
        return ['id' => $d->id, 'contexto' => $contexto, 'revisao' => $d->contexto->revisao, 'trocas'=>$trocas,
            'posicaoTrocada' => $fatos['posicao'] ?? null, 'token' => hash_hmac('sha256', $d->id, $d->contexto->semente), 'politica' => $d->contexto->politica, 'instante' => $d->contexto->instante->format(DATE_ATOM),
            'itens' => $itens, 'publicada' => $itens ? max(array_column($itens, 'publicada')) : null, 'criterio' => $v['criterio'], 'analise' => $v['analise']] + ($fixa ? ['fixa'=>$fixa] : []);
    }

    public function consultar(string $id, string $sessao): array
    {
        $q = $this->db->prepare('SELECT memoria, expira>UTC_TIMESTAMP() AS vigente FROM agb_comparacao
            WHERE id=UNHEX(?) AND sessao=UNHEX(?)');
        $q->execute([$id, $sessao]);
        $r = $q->fetch();
        if (!$r) {
            throw new Falha(404, 'ausente', 'Comparação indisponível.');
        }
        if (!$r['vigente']) {
            throw new Falha(409, 'atualizar', 'Atualize a feira para comparar ofertas válidas.');
        }
        $memoria = json_decode($r['memoria'], true, 32, JSON_THROW_ON_ERROR);
        $d = Motor::reproduzir($r['memoria'], $id);
        $contexto = $memoria['fatos']['contexto'] ?? null;
        $ordem = $d->valores['ordem'];
        if ($contexto && $ordem && !$this->sql('SELECT 1 FROM agb_descoberta WHERE contexto=UNHEX(?) AND atual=UNHEX(?)
            AND expira>UTC_TIMESTAMP()', [$contexto,$id])->fetchColumn()) {
            throw new Falha(409, 'atualizar', 'A dupla mudou.');
        }
        if (!$ordem) {
            return self::projetar($d, [], $contexto);
        }
        $atuais = $this->catalogo->atuais($ordem);
        foreach ($memoria['fatos']['ofertas'] as $anterior) {
            $o = $anterior['id'];
            if (in_array($o, $ordem, true) && (!isset($atuais[$o])
                || self::fatos($atuais[$o], $anterior['demanda'], 'retirada', isset($anterior['categoria_id'])) !== $anterior)) {
                throw new Falha(409, 'atualizar', 'As condições mudaram. Atualize para comparar.');
            }
        }
        return self::projetar($d, $atuais, $contexto, $memoria['fatos']);
    }

    public function registrar(string $id, string $sessao, int $posicao, string $evento): void
    {
        $par = $this->consultar($id, $sessao);
        if ($posicao < 1 || $posicao > count($par['itens']) || !in_array($evento, ['visivel', 'abrir'], true)) {
            throw new Falha(400, 'evento', 'Evento inválido.');
        }
        $this->gravarExposicao($id, $posicao, $evento);
    }

    public function registrarAbertura(string $id, string $sessao, string $oferta): void
    {
        $par = $this->consultar($id, $sessao);
        $posicao = array_search($oferta, array_column($par['itens'], 'id'), true);
        if ($posicao === false) {
            throw new Falha(404, 'ausente', 'Oferta fora da comparação.');
        }
        $this->gravarExposicao($id, $posicao + 1, 'abrir');
    }

    private function gravarExposicao(string $id, int $posicao, string $evento): void
    {
        try {
            $q = $this->db->prepare('INSERT INTO agb_exposicao (comparacao,posicao,evento) VALUES (UNHEX(?),?,?)');
            $q->execute([$id, $posicao, $evento]);
        } catch (PDOException $erro) {
            if (($erro->errorInfo[1] ?? 0) !== 1062) {
                throw $erro;
            }
        }
    }
}
