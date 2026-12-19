<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

use DomainException;
use OverflowException;

final class Exato
{
    public static function inteiro(array $dados, string $campo, int $min = 0, int $max = PHP_INT_MAX): int
    {
        $valor = $dados[$campo] ?? null;
        if (!is_int($valor) || $valor < $min || $valor > $max) {
            throw new DomainException("Campo ausente ou fora do intervalo: $campo");
        }
        return $valor;
    }

    public static function produto(int ...$fatores): int
    {
        $valor = 1;
        foreach ($fatores as $fator) {
            $valor *= $fator;
            if (!is_int($valor)) {
                throw new OverflowException('Produto fora da escala inteira.');
            }
        }
        return $valor;
    }

    // Quocientes inteiros sucessivos evitam transbordo nos produtos cruzados.
    public static function compararRazoes(int $an, int $ad, int $bn, int $bd): int
    {
        $sentido = 1;
        while (true) {
            $comparacao = intdiv($an, $ad) <=> intdiv($bn, $bd);
            if ($comparacao !== 0) {
                return $sentido * $comparacao;
            }
            $ar = $an % $ad;
            $br = $bn % $bd;
            if ($ar === 0 || $br === 0) {
                return $sentido * ($ar <=> $br);
            }
            [$an, $ad, $bn, $bd] = [$ad, $ar, $bd, $br];
            $sentido = -$sentido;
        }
    }

    public static function divisao(int $n, int $d, bool $teto = false): int
    {
        if ($d <= 0 || $n < 0) {
            throw new DomainException('Razão inválida.');
        }
        $resto = $n % $d;
        return intdiv($n, $d) + (int)($teto ? $resto > 0 : $resto >= $d - $resto);
    }
}

final class Precos
{
    private const BASE = ['g' => [1000, 'kg'], 'ml' => [1000, 'L'], 'un' => [12, 'dúzia']];

    public static function calcular(array $f): array
    {
        [$escala, $referencia] = self::BASE[$f['unidade'] ?? ''] ?? throw new DomainException('Unidade inválida.');
        $preco = Exato::inteiro($f, 'preco', 1);
        $conteudo = Exato::inteiro($f, 'conteudo', 1);
        $demanda = Exato::inteiro($f, 'demanda', 1);
        $pacotes = max(Exato::inteiro($f, 'minimo', 1), Exato::divisao($demanda, $conteudo, true));
        $disponivel = $pacotes <= Exato::inteiro($f, 'saldo');
        $numerador = Exato::produto($preco, $escala);
        $encargos = array_key_exists('encargos', $f) && $f['encargos'] === null
            ? null : Exato::inteiro($f, 'encargos');
        $total = !$disponivel || $encargos === null ? null : Exato::produto($preco, $pacotes) + $encargos;
        if (is_float($total)) {
            throw new \OverflowException('Desembolso fora da escala inteira.');
        }
        return compact('numerador', 'conteudo', 'referencia', 'pacotes', 'disponivel', 'total')
            + ['unitario' => Exato::divisao($numerador, $conteudo)];
    }

    // FC01. O fator de conversão é comum à dupla e cancela nos produtos cruzados.
    private static function comparar(array $a, array $b): int
    {
        return Exato::produto($a['preco'], $b['conteudo']) <=> Exato::produto($b['preco'], $a['conteudo']);
    }

    public static function alternativas(array $ofertas, array $par, int $lado): array
    {
        $mantida = $par[1-$lado];
        $atual = $par[$lado];
        return array_filter($ofertas, static fn(array $o) => $o['banca'] !== $mantida['banca']
            && $o['lote'] !== $mantida['lote'] && $o['id'] !== $atual['id'] && $o['lote'] !== $atual['lote']);
    }

    public static function trocar(array $f, int $teto, ?string $semente): array
    {
        $ofertas = array_column($f['ofertas'], null, 'id');
        $lado = Exato::inteiro($f, 'posicao', 1, 2) - 1;
        $par = array_map(static fn($id) => $ofertas[$id], $f['anteriores']);
        $mantida = $par[1 - $lado];
        $vistas = array_flip($f['vistas']);
        $reiniciar = false;
        if ($f['circular'] ?? false) {
            $possiveis = self::alternativas($ofertas, $par, $lado);
            $novas = array_diff_key($possiveis, $vistas);
            $reiniciar = !$novas && (bool)$possiveis;
            $novas = $novas ?: $possiveis;
        } else {
            // Memórias anteriores conservam a regra vigente quando foram gravadas.
            $bancas = array_column($par, 'banca');
            $lotesVistos = array_column(array_intersect_key($ofertas, $vistas), 'lote');
            $novas = array_filter($ofertas, static fn($o) => !isset($vistas[$o['id']])
                && !in_array($o['banca'], $bancas, true) && !in_array($o['lote'], $lotesVistos, true));
        }
        $criterio = 'sem_alternativa';
        if ($novas) {
            $escolha = self::selecionar(['modo' => $f['modo'], 'ofertas' => [$mantida, ...array_values($novas)]], $teto, $semente);
            $alternativas = array_values(array_diff($escolha['ordem'], [$mantida['id']]));
            $par[$lado] = $ofertas[$alternativas[0]];
            $criterio = 'troca_' . ($escolha['criterio'] === 'antecipacao_no_teto' && $alternativas[0] === $escolha['ordem'][0]
                ? 'preco_unitario' : $escolha['criterio']);
        }
        $resultado = self::selecionar(['modo' => 'preco', 'ofertas' => $par], $teto, $semente);
        $resultado['ordem'] = array_column($par, 'id');
        $resultado['criterio'] = $criterio;
        return $resultado + ($reiniciar ? ['reiniciarCiclo'=>true] : []);
    }

    public static function selecionar(array $f, int $teto, ?string $semente = null): array
    {
        $modo = $f['modo'] ?? '';
        $itens = $f['ofertas'] ?? null;
        if (!in_array($modo, ['preco', 'antecipar', 'sabado'], true)
            || !is_array($itens) || !array_is_list($itens) || count($itens) > 1000) {
            throw new DomainException('Modo ou conjunto inválido.');
        }
        $candidatas = $vistos = [];
        $grupo = null;
        foreach ($itens as $o) {
            foreach (['id', 'banca', 'produto'] as $campo) {
                if (!is_string($o[$campo] ?? null) || trim($o[$campo]) === '') {
                    throw new DomainException("Identificação ausente: $campo");
                }
            }
            Exato::inteiro($o, 'retirada', 1);
            $precos = self::calcular($o);
            // Decisões anteriores continuam usando o produto gravado na memória.
            $familia = isset($o['categoria_id']) ? ['categoria', $o['categoria_id']] : ['produto', $o['produto']];
            $chave = [$familia, $o['unidade']];
            $grupo ??= $chave;
            if ($grupo !== $chave || isset($vistos[$o['id']])) {
                throw new DomainException('Produtos incompatíveis ou oferta duplicada.');
            }
            $vistos[$o['id']] = true;
            if ($precos['disponivel'] && $precos['total'] !== null) {
                $o['calculo'] = $precos;
                $candidatas[] = $o;
            }
        }
        usort($candidatas, static function (array $a, array $b) use ($semente): int {
            $preco = self::comparar($a, $b);
            if ($preco !== 0 || $semente === null) {
                return $preco ?: strcmp($a['id'], $b['id']);
            }
            $equivalencia = [$a['calculo']['total'], $a['retirada'], $a['acucar'] ?? '']
                <=> [$b['calculo']['total'], $b['retirada'], $b['acucar'] ?? ''];
            if ($equivalencia !== 0) {
                return $equivalencia;
            }
            $vez = strcmp(hash('sha256', $semente . $a['banca']), hash('sha256', $semente . $b['banca']));
            return $vez ?: strcmp($a['id'], $b['id']);
        });
        if ($modo === 'sabado') {
            $sabado = static fn($o) => (new \DateTimeImmutable('@' . $o['retirada']))
                ->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('N') === '6';
            $candidatas = array_merge(array_filter($candidatas, $sabado),
                array_filter($candidatas, static fn($o) => !$sabado($o)));
        }
        if (isset($f['fixa'])) {
            // No detalhe, a oferta escolhida ocupa a primeira posição e o preço ordena as alternativas.
            $fixa = array_search($f['fixa'],array_column($candidatas,'id'),true);
            if ($fixa === false) {
                throw new DomainException('Oferta de referência indisponível.');
            }
            $primeira = $candidatas[$fixa];
            unset($candidatas[$fixa]);
            array_unshift($candidatas,$primeira);
        }
        $lotes = [];
        $candidatas = array_values(array_filter($candidatas, static function (array $o) use (&$lotes): bool {
            $lote = $o['lote'] ?? $o['id'];
            if (isset($lotes[$lote])) {
                return false;
            }
            return $lotes[$lote] = true;
        }));
        $a = $candidatas[0] ?? null;
        $b = null;
        $criterio = $modo === 'sabado' ? 'preferencia_sabado' : 'preco_unitario';
        foreach ($candidatas as $o) {
            if ($a['banca'] === $o['banca']) {
                continue;
            }
            $b ??= $o;
            if ($modo !== 'antecipar' || $o['retirada'] >= $a['retirada']) {
                continue;
            }
            // FC04. Teto em pontos-base aplicado à oferta de menor preço.
            if (Exato::compararRazoes(Exato::produto($o['preco'], $a['conteudo']),
                Exato::produto($a['preco'], $o['conteudo']), 10000 + $teto, 10000) <= 0) {
                $criterio = 'antecipacao_no_teto';
                $b = $o;
                break;
            }
        }
        $par = array_values(array_filter([$a, $b]));
        $saida = ['ordem' => array_column($par, 'id'), 'criterio' => $criterio,
            'calculos' => array_column($par, 'calculo', 'id'), 'analise' => null];
        if (!$b) {
            return $saida;
        }
        [$menor, $maior] = self::comparar($a, $b) <= 0 ? [$a, $b] : [$b, $a];
        $base = Exato::produto($maior['preco'], $menor['conteudo']);
        $delta = $base - Exato::produto($menor['preco'], $maior['conteudo']);
        $escala = self::BASE[$menor['unidade']][0];
        $divisor = Exato::produto($menor['conteudo'], $maior['conteudo']);
        $diferenca = Exato::produto($delta, $escala);
        // FC03. Arredondar apenas ao projetar a diferença e o percentual para exibição.
        $saida['analise'] = [
            'menor' => $menor['id'], 'maior' => $maior['id'], 'razao' => [$delta, $base],
            'decimosPercentuais' => Exato::divisao(Exato::produto($delta, 1000), $base),
            'economia' => Exato::divisao($diferenca, $divisor),
        ];
        if ($semente !== null) {
            $saida['analise']['diferencaExata'] = [$diferenca, $divisor];
            $saida['analise']['subcentavo'] = $diferenca > 0 && $diferenca < $divisor;
        }
        return $saida;
    }
}
