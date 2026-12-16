<?php
declare(strict_types=1);

namespace Agrobanc\Nucleo;

use DomainException;

final class Resultado
{
    public static function cotar(array $f, int $bonus): array
    {
        $livre = Exato::inteiro($f, 'verba') - Exato::inteiro($f, 'comprometido', 0, $f['verba'])
            - Exato::inteiro($f, 'gastoLiquido');
        if ($livre < 0 || !is_bool($f['elegivel'] ?? null) || !in_array($f['pagador'] ?? '', ['plataforma', 'banca'], true)) {
            throw new DomainException('Dados da campanha inconsistentes.');
        }
        $valor = min($bonus, Exato::inteiro($f, 'produtos', 1));
        $motivo = !$f['elegivel'] ? 'inelegivel' : ($valor > $livre ? 'recotar' : 'cotacao');
        return ['motivo' => $motivo, 'livre' => $livre, 'beneficio' => $motivo === 'cotacao' ? $valor : 0,
            'pagador' => $f['pagador']];
    }

    private static function base(array $ids): array
    {
        $base = [];
        foreach ($ids as $id) {
            if (!is_string($id) || $id === '') {
                throw new DomainException('Identificador de coorte inválido.');
            }
            $base[$id] = true;
        }
        return $base;
    }

    public static function cumprimento(array $f): array
    {
        $corte = Exato::inteiro($f,'corte',1);
        // Uma população elegível deve vir de um recorte fixado antes da exposição.
        $base = isset($f['compradores']) ? self::base($f['compradores']) : null;
        $atendidos = $vistos = [];
        $contagens = ['confirmados'=>0,'cumpridos'=>0,'pendentes'=>0,'cancelados'=>0,'estornados'=>0];
        $origens = ['direta'=>0,'comparacao'=>0,'indeterminada'=>0];
        $ocorreu = static fn($pedido,$evento) => is_int($pedido[$evento] ?? null) && $pedido[$evento] > 0 && $pedido[$evento] <= $corte;
        foreach ($f['pedidos'] as $pedido) {
            $id = $pedido['id'];
            $comprador = $pedido['comprador'];
            if (isset($vistos[$id])) {
                if ($vistos[$id] !== $pedido) {
                    throw new DomainException('Evidências conflitantes no corte.');
                }
                continue;
            }
            $vistos[$id] = $pedido;
            if ($base !== null && !isset($base[$comprador])) {
                continue;
            }
            $contagens['confirmados']++;
            $origens[$pedido['origem'] ?? 'indeterminada']++;
            $estado = match (true) {
                $ocorreu($pedido,'cancelado') => 'cancelados',
                $ocorreu($pedido,'estorno') => 'estornados',
                $ocorreu($pedido,'saida') && $ocorreu($pedido,'pagamento') && $ocorreu($pedido,'recebido') => 'cumpridos',
                default => 'pendentes',
            };
            $contagens[$estado]++;
            if ($estado === 'cumpridos') {
                $atendidos[$comprador] = true;
            }
        }
        return $contagens + ['atendidos'=>count($atendidos),'elegiveis'=>$base === null ? null : count($base),
            'participacao'=>$base ? [count($atendidos),count($base)] : null,'origens'=>$origens,
            'vendasExternas'=>Exato::inteiro($f + ['vendasExternas'=>0],'vendasExternas')];
    }

    // Um retrato consolidado por pedido no corte. A mesma chave com outro estado é ambígua.
    public static function apurar(array $f, int $bonus): array
    {
        $inicio = Exato::inteiro($f, 'inicio', 1);
        $fim = Exato::inteiro($f, 'fim', $inicio);
        Exato::inteiro($f, 'corte', $fim);
        if ($inicio === $fim || !is_string($f['mercado'] ?? null) || $f['mercado'] === ''
            || !isset($f['compradores'], $f['bancas'], $f['pedidos']) || !is_array($f['pedidos'])) {
            throw new DomainException('Janela ou população ausente.');
        }
        $compradores = self::base($f['compradores']);
        $bancas = self::base($f['bancas']);
        $atendidos = $vendedoras = $vistos = [];
        $cumpridos = $cancelados = $pendentes = $desconhecidos = $externos = 0;
        foreach ($f['pedidos'] as $p) {
            $id = $p['id'] ?? null;
            if (!is_string($id) || $id === '' || !is_string($p['comprador'] ?? null) || !is_string($p['banca'] ?? null)) {
                throw new DomainException('Pedido sem identificação.');
            }
            if (isset($vistos[$id])) {
                if ($vistos[$id] !== $p) {
                    throw new DomainException('Estados conflitantes no corte.');
                }
                continue;
            }
            $vistos[$id] = $p;
            $data = Exato::inteiro($p, 'confirmado', 1);
            if ($data < $inicio || $data >= $fim || !isset($compradores[$p['comprador']], $bancas[$p['banca']])) {
                $externos++;
                continue;
            }
            $evento = Exato::inteiro($p, 'observado', $data);
            $estado = $evento > $f['corte'] ? 'pendente' : ($p['estado'] ?? null);
            switch ($estado) {
                case 'cumprido':
                    $atendidos[$p['comprador']] = $vendedoras[$p['banca']] = true;
                    $cumpridos++;
                    break;
                case 'cancelado':
                    $cancelados++;
                    break;
                case 'pendente':
                    $pendentes++;
                    break;
                default:
                    $desconhecidos++;
            }
        }
        $confirmados = $cumpridos + $cancelados + $pendentes + $desconhecidos;
        $contagens = compact('confirmados', 'cumpridos', 'cancelados', 'pendentes', 'desconhecidos', 'externos');
        $n = count($compradores);
        $m = count($bancas);
        $taxas = ['compradores' => $n ? [count($atendidos), $n] : null,
            'bancas' => $m ? [count($vendedoras), $m] : null,
            'cancelamento' => $confirmados ? [$cancelados, $confirmados] : null];
        if (!$n || !$m || !$confirmados || !isset($f['variavel'], $f['outros'], $f['fixos'])) {
            return $contagens + $taxas + ['triagem' => 'inconclusiva'];
        }
        // Cenário de ticket constante. Os limites mantêm todas as somas dentro do inteiro de 64 bits.
        $ticket = Exato::inteiro($f, 'ticket', 1, 100000000);
        $taxa = Exato::inteiro($f, 'taxa', 0, 10000);
        $variavel = Exato::inteiro($f, 'variavel', 0, 100000000);
        $outros = Exato::inteiro($f, 'outros', 0, 1000000000000);
        $fixos = Exato::inteiro($f, 'fixos', 0, 1000000000000);
        $verba = Exato::inteiro($f, 'verba', 0, 1000000000000);
        if ($cumpridos > 10000000) {
            throw new DomainException('Volume fora do limite de simulação.');
        }
        $comissao = Exato::divisao($ticket * $taxa, 10000);
        $vendas = $ticket * $cumpridos;
        $receita = $comissao * $cumpridos;
        $custos = $variavel * $cumpridos + $outros;
        $bonus = min($bonus, $ticket);
        $incentivo = $bonus * $cumpridos;
        $margem = $receita - $custos - $incentivo;
        $resultado = $margem - $fixos;
        return $contagens + $taxas + compact('vendas', 'comissao', 'receita', 'custos', 'incentivo', 'margem',
            'fixos', 'resultado', 'verba', 'bonus', 'outros', 'variavel') + ['porElegivel' => [$resultado, $n]];
    }

    private static function compararTaxas(array $a, array $b): int
    {
        return Exato::produto($a[0], $b[1]) <=> Exato::produto($b[0], $a[1]);
    }

    public static function comparar(array $f, int $bonus): array
    {
        // A mesma população, mercado, janela e corte são usados nos dois cenários.
        $base = array_intersect_key($f, array_flip(['inicio', 'fim', 'corte', 'mercado', 'compradores', 'bancas']));
        $a = self::apurar($base + $f['referencia'], 0);
        $b = self::apurar($base + $f['candidata'], $bonus);
        if (!isset($a['resultado'], $b['resultado']) || !$b['cumpridos']
            || $a['pendentes'] || $b['pendentes'] || $a['desconhecidos'] || $b['desconhecidos']) {
            return compact('a', 'b') + ['triagem' => 'inconclusiva'];
        }
        $meta = max(0, $a['resultado']);
        $folga = $b['receita'] - $b['custos'] - $b['fixos'] - $meta;
        $maximo = $folga < 0 ? null : intdiv(min($b['verba'], $b['vendas'], $folga), $b['cumpridos']);
        $unitario = $b['comissao'] - $b['variavel'] - $b['bonus'];
        $minimo = $unitario <= 0 ? null : Exato::divisao($meta + $b['fixos'] + $b['outros'], $unitario, true);
        $coberto = $b['bonus'] ? intdiv($b['verba'], $b['bonus']) : null;
        $criterios = [
            'compradores' => self::compararTaxas($b['compradores'], $a['compradores']) > 0,
            'bancas' => self::compararTaxas($b['bancas'], $a['bancas']) >= 0,
            'cancelamento' => self::compararTaxas($b['cancelamento'], $a['cancelamento']) <= 0,
            'verba' => $b['incentivo'] <= $b['verba'],
            'resultado' => $b['resultado'] >= $meta,
        ];
        $triagem = in_array(false, $criterios, true) ? 'não ampliar' : 'enviar à revisão';
        return compact('a', 'b', 'meta', 'maximo', 'minimo', 'coberto', 'criterios', 'triagem');
    }
}
