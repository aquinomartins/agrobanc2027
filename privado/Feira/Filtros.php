<?php
declare(strict_types=1);

namespace Agrobanc\Feira;

use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\Elegibilidade;

final class Filtros
{
    public static function ler(array $entrada): array
    {
        if (!array_key_exists('categoria',$entrada) && array_key_exists('categoriaBase',$entrada)) {
            $entrada['categoria'] = $entrada['categoriaBase'];
        }
        if (!array_key_exists('ordem',$entrada) && array_key_exists('ordemBase',$entrada)) {
            $entrada['ordem'] = $entrada['ordemBase'];
        }
        $p = [
            'q' => '', 'ordem' => 'antecipar', 'dia' => '0', 'pagina' => '1', 'regiao' => '', 'categoria' => '',
            'variedade' => '', 'unidade' => '', 'quantidade' => '', 'precoMax' => '',
            'semAcucar' => '0', 'modalidade' => 'retirada', 'preferencia' => 'antecipar',
        ];
        foreach ($p as $chave => $valor) {
            if (array_key_exists($chave, $entrada)) {
                if (!is_string($entrada[$chave]) || !preg_match('/\A[^\p{C}]{0,80}\z/u', $entrada[$chave])) {
                    self::invalido();
                }
                $p[$chave] = trim($entrada[$chave]);
            }
        }
        if (!in_array($p['ordem'], ['preco', 'antecipar'], true)
            || !in_array($p['preferencia'], ['antecipar', 'sabado'], true)
            || !in_array($p['modalidade'], ['retirada', 'entrega'], true)
            || !in_array($p['unidade'], ['', 'g', 'ml', 'un'], true)
            || !in_array($p['semAcucar'], ['0', '1'], true)
            || !preg_match('/^(?:[a-fA-F0-9]{32})?$/D', $p['regiao'])
            || !preg_match('/^(?:[a-fA-F0-9]{32})?$/D', $p['categoria'])
            || !preg_match('/^[0-7]$/D', $p['dia'])
            || !preg_match('/^[1-9][0-9]{0,3}$/D', $p['pagina'])) {
            self::invalido();
        }
        if ($p['quantidade'] !== '' && ($p['unidade'] === '' || !preg_match('/^[1-9][0-9]{0,5}$/D', $p['quantidade']))) {
            self::invalido();
        }
        $centavos = 0;
        if ($p['precoMax'] !== '') {
            if (!preg_match('/^(\d{1,7})(?:[.,](\d{1,2}))?$/D', $p['precoMax'], $m)) {
                self::invalido();
            }
            $centavos = (int)$m[1] * 100 + (int)str_pad($m[2] ?? '', 2, '0');
            if ($centavos < 1) {
                self::invalido();
            }
        }
        return [
            'pagina' => (int)$p['pagina'], 'busca' => $p, 'modo' => $p['ordem'] === 'preco' ? 'preco' : $p['preferencia'],
            'demanda' => $p['quantidade'] === '' ? 1 : (int)$p['quantidade'],
            'q' => $p['q'], 'regiao' => strtoupper($p['regiao']), 'categoria'=>strtoupper($p['categoria']), 'variedade' => Elegibilidade::variedade($p['variedade']),
            'dia' => (int)$p['dia'], 'unidade' => $p['unidade'], 'semAcucar' => $p['semAcucar'] === '1',
            'modalidade' => $p['modalidade'], 'precoMax' => $centavos,
        ];
    }

    private static function invalido(): never
    {
        throw new Falha(400, 'filtros', 'Confira os filtros, a quantidade e a unidade.');
    }
}
