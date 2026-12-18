<?php
declare(strict_types=1);

namespace Agrobanc\Mecanismos;

use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;

final class Ensaio
{
    public const ESCOPO = 'mecanismos_homologacao';

    public static function executar(int $teto, int $bonus, DateTimeImmutable $agora): array
    {
        $motor = new Motor([new Politica(self::ESCOPO,0,253402300799,$teto,$bonus,true)]);
        $hora = $agora->getTimestamp();
        $base = ['produto'=>'polpa','unidade'=>'g','conteudo'=>1000,'demanda'=>1000,'minimo'=>1,'saldo'=>10,'encargos'=>0];
        $ofertas = [
            ['id'=>'menor','banca'=>'A','preco'=>1000,'retirada'=>$hora+10800] + $base,
            ['id'=>'normal','banca'=>'B','preco'=>1030,'retirada'=>$hora+10800] + $base,
            ['id'=>'antecipada','banca'=>'C','preco'=>1050,'retirada'=>$hora+3600] + $base,
        ];
        $dados = [
            Tipo::Ordenacao->value=>['modo'=>'antecipar','ofertas'=>$ofertas],
            Tipo::Incentivo->value=>['elegivel'=>true,'produtos'=>1000,'verba'=>12000,'comprometido'=>1000,
                'gastoLiquido'=>500,'pagador'=>'plataforma'],
        ];
        $decisoes = [];
        foreach ($dados as $tipo=>$fatos) {
            $d = $motor->pedir(Tipo::from($tipo),'ensaio',self::ESCOPO,1,$agora,$fatos,true);
            $decisoes[$tipo] = ['id'=>$d->id,'memoria'=>$motor->memoria($d,$fatos),'valores'=>$d->valores];
        }
        return ['instante'=>$agora->format('U.u'),'decisoes'=>$decisoes];
    }

    public static function conferir(array $v): bool
    {
        if (!is_string($v['ensaio'])) {
            return false;
        }
        try {
            $registro = json_decode($v['ensaio'],true,20,JSON_THROW_ON_ERROR);
            $instante = new DateTimeImmutable('@' . $registro['instante']);
            $agora = DateTimeImmutable::createFromInterface($instante)->setTimezone(new \DateTimeZone('UTC'));
            return json_encode(self::executar($v['teto'],$v['bonus'],$agora),JSON_THROW_ON_ERROR) === $v['ensaio'];
        } catch (\Exception) {
            return false;
        }
    }
}
