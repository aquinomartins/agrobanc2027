<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

use DateTimeImmutable;
use DomainException;

final readonly class Politica
{
    public function __construct(
        public string $escopo,
        public int $inicio,
        public int $fim,
        public int $teto,
        public int $bonus,
        public bool $rascunho = false,
    ) {
        if (trim($escopo) === '' || $inicio < 0 || $fim <= $inicio || $teto < 0 || $teto > 10000
            || $bonus < 0 || $bonus > 100000000) {
            throw new DomainException('Política fora dos limites.');
        }
    }

    public function clonar(int $teto, int $bonus): self
    {
        return new self($this->escopo, $this->inicio, $this->fim, $teto, $bonus, true);
    }

    public function versao(): string
    {
        return hash('sha256', json_encode($this, JSON_THROW_ON_ERROR));
    }
}

final readonly class Motor implements Avaliador
{
    public const VERSAO = '2.0.0';
    private const ACOES = ['D01' => 'Autorizar', 'D02' => 'Gerir catálogo', 'D03' => 'Definir elegibilidade', 'D04' => 'Calcular preço', 'D05' => 'Ordenar ofertas',
        'D06' => 'Trocar oferta', 'D07' => 'Interagir com a feira', 'D08' => 'Cotar incentivo', 'D09' => 'Aceitar pedido', 'D10' => 'Conciliar pedido', 'D11' => 'Comparar resultados', 'D12' => 'Tratar exceção do pedido',
        'D13' => 'Gerir versões'];
    private const DEPENDENCIAS = ['D05' => ['D04'], 'D06' => ['D03','D04','D05'], 'D09' => ['D04','D08'], 'D10' => ['D09'], 'D11' => ['D08','D10']];

    public function __construct(private array $politicas)
    {
        self::validarGrafo(self::DEPENDENCIAS);
        foreach ($politicas as $i => $p) {
            foreach ($politicas as $j => $q) {
                if ($j !== $i && $p->escopo === $q->escopo && $p->inicio < $q->fim && $q->inicio < $p->fim) {
                    throw new DomainException('Vigências sobrepostas.');
                }
            }
        }
    }

    public static function validarGrafo(array $grafo): void
    {
        $visitar = static function (string $no, array $caminho) use (&$visitar, $grafo): void {
            if (isset($caminho[$no]) || !Tipo::tryFrom($no)) {
                throw new DomainException('Dependência cíclica ou desconhecida.');
            }
            $caminho[$no] = true;
            foreach ($grafo[$no] ?? [] as $filho) {
                $visitar($filho, $caminho);
            }
        };
        foreach (array_keys($grafo) as $no) {
            $visitar($no, []);
        }
    }

    private function resolver(string $escopo, int $agora, bool $simulacao): Politica
    {
        foreach ($this->politicas as $p) {
            if ($escopo === $p->escopo && $agora >= $p->inicio && $agora < $p->fim && ($simulacao || !$p->rascunho)) {
                return $p;
            }
        }
        throw new DomainException('Nenhuma política aplicável.');
    }

    public function pedir(Tipo $tipo, string $ator, string $escopo, int $revisao, DateTimeImmutable $data,
        array $fatos, bool $simulacao = false, ?string $semente = null): Decisao
    {
        $p = $this->resolver($escopo, $data->getTimestamp(), $simulacao);
        $acao = self::ACOES[$tipo->value] ?? 'Indisponível';
        $c = new Contexto($tipo, $ator, $acao, $escopo, $revisao, $p->versao(), $data,
            hash('sha256', json_encode($fatos, JSON_THROW_ON_ERROR)), $simulacao, $semente);
        return $this->avaliar($c, $fatos);
    }

    public function avaliar(Contexto $contexto, array $fatos): Decisao
    {
        $c = $contexto;
        $p = $this->resolver($c->recurso, $c->instante->getTimestamp(), $c->simulacao);
        if ($c->politica !== $p->versao() || trim($c->ator) === ''
            || $c->hashFatos !== hash('sha256', json_encode($fatos, JSON_THROW_ON_ERROR))) {
            throw new DomainException('Vínculo inválido.');
        }
        $motivo = match (true) {
            !isset(self::ACOES[$c->tipo->value]) => 'politica_nao_implementada',
            self::ACOES[$c->tipo->value] !== $c->acao => 'finalidade_invalida',
            $c->tipo === Tipo::Acesso && !Acesso::permitido($c, $fatos) => 'acesso_negado',
            $c->tipo === Tipo::Catalogo && !Catalogo::permitido($c, $fatos) => 'catalogo_negado',
            !$c->simulacao && (($c->tipo === Tipo::Resultado && ($fatos['modo'] ?? '') !== 'cumprimento') || ($c->tipo === Tipo::Incentivo
                && (($fatos['campanhaAtiva'] ?? null) !== false || $p->bonus !== 0))) => 'somente_simulacao',
            $c->tipo === Tipo::Conciliacao => Conciliacao::motivo($c,$fatos),
            $c->tipo === Tipo::Intervencao => ExcecaoPedido::motivo($c,$fatos),
            $c->tipo === Tipo::Politica => GestaoPolitica::motivo($c,$fatos),
            $c->tipo === Tipo::Resultado && ($fatos['modo'] ?? '') === 'cumprimento'
                && ($c->recurso !== 'cumprimento' || ($fatos['responsavel'] ?? '') !== $c->ator) => 'escopo_invalido',
            $c->tipo === Tipo::Aceite => Aceite::motivo($c, $fatos),
            $c->tipo === Tipo::Elegibilidade => Elegibilidade::motivo($fatos, $c->instante->getTimestamp()),
            $c->tipo === Tipo::Troca && ($c->ator !== 'publico' || $c->recurso !== 'feira' || $c->revisao < 2
                || $c->semente === null || !isset($fatos['ofertas'],$fatos['anteriores'],$fatos['vistas'])) => 'troca_negada',
            $c->tipo === Tipo::Interacao && !self::interacaoPermitida($c, $fatos) => 'interacao_negada',
            default => 'calculado',
        };
        $valores = $motivo !== 'calculado' ? [] : match ($c->tipo) {
            Tipo::Catalogo => ['operacao' => $fatos['operacao']],
            Tipo::Acesso => ['operacao' => $fatos['operacao']],
            Tipo::Elegibilidade => ['oferta' => $fatos['oferta']['id']],
            Tipo::Preco => Precos::calcular($fatos),
            Tipo::Ordenacao => Precos::selecionar($fatos, $p->teto, $c->semente),
            Tipo::Troca => Precos::trocar($fatos, $p->teto, $c->semente),
            Tipo::Interacao => ['operacao' => $fatos['operacao']],
            Tipo::Incentivo => $c->simulacao ? Resultado::cotar($fatos, $p->bonus) : ['motivo'=>'sem_campanha','beneficio'=>0],
            Tipo::Aceite => ['intencao'=>$fatos['intencao'],'total'=>$fatos['termos']['total'],'pacotes'=>$fatos['termos']['pacotes'],
                'lote'=>$fatos['termos']['lote']],
            Tipo::Conciliacao => Conciliacao::efeito($fatos),
            Tipo::Intervencao => array_intersect_key($fatos,array_flip(['caso','operacao','desfecho','quantidade'])),
            Tipo::Politica => array_intersect_key($fatos,array_flip(['operacao','versao','ativa','anterior','resumo','revisao','assinatura'])),
            Tipo::Resultado => ($fatos['modo'] ?? '') === 'cumprimento' ? Resultado::cumprimento($fatos) : Resultado::comparar($fatos, $p->bonus),
        };
        $expira = min($p->fim, $c->instante->getTimestamp() + 300);
        $id = hash('sha256', json_encode([self::VERSAO, $c, $valores, $motivo], JSON_THROW_ON_ERROR));
        return new Decisao($c, $id, self::VERSAO, $motivo === 'calculado', $motivo,
            new DateTimeImmutable('@' . $expira), $valores);
    }

    private static function interacaoPermitida(Contexto $c, array $fatos): bool
    {
        if ($c->simulacao || ($fatos['titular'] ?? '') !== $c->ator || ($fatos['autorizada'] ?? false) !== true) {
            return false;
        }
        return match ($fatos['operacao'] ?? '') {
            'favorito', 'seguir', 'estatistica', 'alertaSalvar', 'alertaEstado', 'regiaoPreferida' => $c->recurso === 'conta:' . $c->ator,
            'conversaAbrir' => ($fatos['lado'] ?? '') === 'comprador' && preg_match('/^oferta:[A-F0-9]{32}$/D', $c->recurso) === 1,
            'mensagens', 'mensagemEnviar' => in_array($fatos['lado'] ?? '', ['comprador','banca'], true)
                && preg_match('/^conversa:[A-F0-9]{32}$/D', $c->recurso) === 1,
            default => false,
        };
    }

    // Somente fatos econômicos com identificadores opacos. Nunca aceitar um arquivo do cliente como decisão.
    public function memoria(Decisao $d, array $fatos): string
    {
        $c = $d->contexto;
        if ($this->avaliar($c, $fatos) != $d) {
            throw new DomainException('A decisão diverge da avaliação.');
        }
        $p = $this->resolver($c->recurso, $c->instante->getTimestamp(), $c->simulacao);
        return json_encode(['politica' => $p, 'fatos' => $fatos, 'decisao' => $d], JSON_THROW_ON_ERROR);
    }

    public static function reproduzir(string $json, string $id): Decisao
    {
        $m = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        if (!isset($m['politica'], $m['fatos'], $m['decisao']['contexto']['instante']['date'])
            || ($m['decisao']['versaoAvaliador'] ?? '') !== self::VERSAO) {
            throw new DomainException('Memória incompleta ou versão indisponível.');
        }
        $c = $m['decisao']['contexto'];
        $instante = new DateTimeImmutable($c['instante']['date'], new \DateTimeZone($c['instante']['timezone']));
        $motor = new self([new Politica(...$m['politica'])]);
        $d = $motor->pedir(Tipo::from($c['tipo']), $c['ator'], $c['recurso'], $c['revisao'], $instante,
            $m['fatos'], $c['simulacao'], $c['semente'] ?? null);
        if (!hash_equals($id, $d->id) || $motor->memoria($d, $m['fatos']) !== $json) {
            throw new DomainException('Memória divergente.');
        }
        return $d;
    }
}
