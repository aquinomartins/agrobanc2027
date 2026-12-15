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

    public static function selecionar(array $f, int $teto): array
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
            $grupo ??= [$o['produto'], $o['unidade']];
            if ($grupo !== [$o['produto'], $o['unidade']] || isset($vistos[$o['id']])) {
                throw new DomainException('Produtos incompatíveis ou oferta duplicada.');
            }
            $vistos[$o['id']] = true;
            if ($precos['disponivel'] && $precos['total'] !== null) {
                $o['calculo'] = $precos;
                $candidatas[] = $o;
            }
        }
        usort($candidatas, static fn($a, $b) => self::comparar($a, $b) ?: strcmp($a['id'], $b['id']));
        if ($modo === 'sabado') {
            $sabado = static fn($o) => (new \DateTimeImmutable('@' . $o['retirada']))
                ->setTimezone(new \DateTimeZone('America/Sao_Paulo'))->format('N') === '6';
            $candidatas = array_merge(array_filter($candidatas, $sabado),
                array_filter($candidatas, static fn($o) => !$sabado($o)));
        }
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
            if (Exato::produto($o['preco'], $a['conteudo'], 10000)
                <= Exato::produto($a['preco'], $o['conteudo'], 10000 + $teto)) {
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
        // FC03. Arredondar apenas ao projetar a diferença e o percentual para exibição.
        $saida['analise'] = [
            'menor' => $menor['id'], 'maior' => $maior['id'], 'razao' => [$delta, $base],
            'decimosPercentuais' => Exato::divisao(Exato::produto($delta, 1000), $base),
            'economia' => Exato::divisao(Exato::produto($delta, $escala),
                Exato::produto($menor['conteudo'], $maior['conteudo'])),
        ];
        return $saida;
    }
}
