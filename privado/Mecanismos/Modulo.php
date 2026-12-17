<?php
declare(strict_types=1);

namespace Agrobanc\Mecanismos;

use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use DateTimeImmutable;
use DateTimeZone;

require_once __DIR__ . '/Ensaio.php';

trait Modulo
{
    private const MECANISMOS = ['mecanismoPainel','mecanismoCriar','mecanismoEnsaiar','mecanismoAprovar','mecanismoAtivar',
        'mecanismoPausar','mecanismoReverter','mecanismoSimularVigente','mecanismoVerEnsaio','mecanismoAuditar'];

    private function versaoMecanismo(string $id): array
    {
        $v = $this->sql('SELECT HEX(id) AS id,autor,teto,bonus,fim,LOWER(HEX(resumo)) AS resumo,ensaio,analista,aprovador,
            LOWER(HEX(assinatura)) AS assinatura,parecer FROM agb_mecanismo_versao WHERE id=UNHEX(?)',[$id])->fetch();
        $this->exigir((bool)$v,404,'ausente');
        return $v;
    }

    private function resumoMecanismo(array $v): string
    {
        return hash('sha256',json_encode([Ensaio::ESCOPO,$v['id'],$v['autor'],$v['teto'],$v['bonus'],$v['fim']],JSON_THROW_ON_ERROR));
    }

    private function assinaturaMecanismo(array $v, string $revisor, string $parecer): string
    {
        return hash('sha256',json_encode([$v['resumo'],hash('sha256',$v['ensaio']),$v['analista'],$revisor,$parecer],JSON_THROW_ON_ERROR));
    }

    private function mecanismoIntegro(array $v): bool
    {
        return is_string($v['resumo']) && hash_equals($this->resumoMecanismo($v),$v['resumo']);
    }

    private function mecanismoAprovado(array $v): bool
    {
        return (bool)$v['aprovador'] && $v['aprovador'] !== $v['autor'] && $this->mecanismoIntegro($v) && Ensaio::conferir($v)
            && hash_equals($this->assinaturaMecanismo($v,$v['aprovador'],$v['parecer']),$v['assinatura']);
    }

    private function painelMecanismo(array $ponteiro): array
    {
        $versoes = $this->sql('SELECT HEX(id) AS id,teto,bonus,fim,LOWER(HEX(resumo)) AS resumo,
            analista IS NOT NULL AS ensaiada,aprovador IS NOT NULL AS aprovada,autor=? AS propria,parecer
            FROM agb_mecanismo_versao ORDER BY (id IN (UNHEX(?),UNHEX(?))) DESC,criada DESC,id DESC LIMIT 40',
            [$this->pessoa['id'],$ponteiro['ativa'],$ponteiro['anterior']])->fetchAll();
        $eventos = $this->sql('SELECT acao,HEX(versao) AS versao,HEX(anterior) AS anterior,
            LOWER(HEX(decisao)) AS decisao,motivo,instante FROM agb_mecanismo_evento ORDER BY numero DESC LIMIT 25')->fetchAll();
        return ['papel'=>$this->papel,'ponteiro'=>$ponteiro,'versoes'=>$versoes,'eventos'=>$eventos];
    }

    private function operarMecanismo(string $acao,array $dados): array
    {
        $op = $this->operador();
        $this->permitir($acao,$op['papel'] ?? '','administracao','',$this->elevado($op));
        $this->exigir(($this->cfg['mecanismos_homologacao'] ?? false) === true,403,'homologacao');
        if ($acao === 'mecanismoAuditar') {
            $id = $this->campo($dados,'id',64);
            $this->exigir(preg_match('/^[a-f0-9]{64}$/D',$id) === 1,422,'campos');
            $memo = $this->sql('SELECT memoria FROM agb_mecanismo_evento WHERE decisao=UNHEX(?)',[$id])->fetchColumn();
            $this->exigir(is_string($memo),404,'ausente');
            return ['decisao'=>Motor::reproduzir($memo,$id)];
        }
        if ($acao === 'mecanismoVerEnsaio') {
            $v = $this->versaoMecanismo($this->idCatalogo($dados,'id'));
            $this->exigir($this->mecanismoIntegro($v) && Ensaio::conferir($v),409,'versaoInvalida');
            $registro = json_decode($v['ensaio'],true,20,JSON_THROW_ON_ERROR);
            $instante = new DateTimeImmutable('@' . $registro['instante']);
            $referencia = Ensaio::executar(500,0,$instante)['decisoes'];
            $exibir = static fn(array $d) => array_intersect_key($d,['id'=>true,'valores'=>true]);
            return ['versao'=>$v['id'],'resumo'=>$v['resumo'],'ensaio'=>array_map($exibir,$registro['decisoes']),
                'referencia'=>array_map($exibir,$referencia)];
        }
        $leitura = in_array($acao,['mecanismoPainel','mecanismoSimularVigente'],true);
        $ponteiro = $this->sql('SELECT HEX(ativa) AS ativa,HEX(anterior) AS anterior,revisao FROM agb_mecanismo_vigente WHERE id=1'
            . ($leitura ? '' : ' FOR UPDATE'))->fetch();
        $this->exigir((bool)$ponteiro,503,'versaoInvalida');
        if ($acao === 'mecanismoPainel') {
            return $this->painelMecanismo($ponteiro);
        }
        $agora = new DateTimeImmutable('now',new DateTimeZone('UTC'));
        if ($acao === 'mecanismoSimularVigente') {
            $v = $ponteiro['ativa'] ? $this->versaoMecanismo($ponteiro['ativa']) : null;
            if ($v && $v['fim'] > $agora->getTimestamp()) {
                $this->exigir($this->mecanismoAprovado($v),503,'versaoInvalida');
            } else {
                $v = ['id'=>null,'teto'=>500,'bonus'=>0];
            }
            $resultado = Ensaio::executar($v['teto'],$v['bonus'],$agora)['decisoes'];
            return ['versao'=>$v['id'],'teto'=>$v['teto'],'bonus'=>$v['bonus'],'simulacao'=>array_map(
                static fn(array $d) => $d['valores'],$resultado)];
        }
        return $this->editarMecanismo($acao,$dados,$ponteiro,$agora);
    }

    private function editarMecanismo(string $acao,array $dados,array $ponteiro,DateTimeImmutable $agora): array
    {
        $operacao = strtolower(substr($acao,strlen('mecanismo')));
        $campos = match ($operacao) {
            'criar' => ['teto','bonus','dias'],
            'ensaiar' => ['id'],
            'aprovar' => ['id','motivo'],
            'ativar' => ['id','revisao','motivo'],
            'pausar','reverter' => ['revisao','motivo'],
        };
        $this->exigir(!array_diff(array_keys($dados),['acao',...$campos]),422,'campos');
        $publicacao = in_array($operacao,['ativar','pausar','reverter'],true);
        if ($publicacao) {
            $this->exigir($this->inteiroCatalogo($dados,'revisao',1,4294967295)===$ponteiro['revisao'],409,'alterado');
        }
        $ator = $this->pessoa['id'];
        $motivo = in_array($operacao,['aprovar','ativar','pausar','reverter'],true) ? $this->campo($dados,'motivo',500) : null;
        $anterior = $ponteiro['ativa'];
        $v = match ($operacao) {
            'criar' => [
                'id'=>strtoupper(bin2hex(random_bytes(16))), 'autor'=>$ator,
                'teto'=>$this->inteiroCatalogo($dados,'teto',0,10000), 'bonus'=>$this->inteiroCatalogo($dados,'bonus',0,100000000),
                'fim'=>$agora->modify('+' . $this->inteiroCatalogo($dados,'dias',1,30) . ' days')->getTimestamp(),
            ],
            'pausar' => [],
            'reverter' => $ponteiro['anterior'] ? $this->versaoMecanismo($ponteiro['anterior']) : [],
            default => $this->versaoMecanismo($this->idCatalogo($dados,'id')),
        };
        if ($operacao === 'criar') {
            $v['resumo'] = $this->resumoMecanismo($v);
        }
        $versao = $v['id'] ?? null;
        $assinatura = $operacao === 'aprovar' && isset($v['ensaio'])
            ? $this->assinaturaMecanismo($v,$ator,$motivo) : ($v['assinatura'] ?? null);
        $fatos = compact('ator','operacao','versao') + $ponteiro + [
            'papel'=>$this->papel,'homologacao'=>true,'elevado'=>true,
            'resumo'=>$v['resumo'] ?? null,'autor'=>$v['autor'] ?? null,'aprovador'=>$v['aprovador'] ?? null,'fim'=>$v['fim'] ?? 0,
            'conteudoIntegro'=>$versao && $this->mecanismoIntegro($v),'ensaiada'=>isset($v['ensaio']),
            'ensaioValido'=>$operacao === 'aprovar' && Ensaio::conferir($v),
            'assinaturaValida'=>$publicacao && $versao && $this->mecanismoAprovado($v),
            'assinatura'=>$assinatura,
            'evidencia'=>$motivo === null ? null : hash('sha256',$motivo),
        ];
        $motor = new Motor([new Politica(Ensaio::ESCOPO,0,253402300799,0,0)]);
        $decisao = $motor->pedir(Tipo::Politica,$ator,Ensaio::ESCOPO,$ponteiro['revisao'],$agora,$fatos);
        $this->exigir($decisao->permitida,409,$decisao->motivo);
        $this->recurso = 'mecanismo:' . ($versao ?? 'referencia');

        match ($operacao) {
            'criar' => $this->sql('INSERT INTO agb_mecanismo_versao (id,autor,teto,bonus,fim,resumo) VALUES (UNHEX(?),?,?,?,?,UNHEX(?))',
                [$versao,$ator,$v['teto'],$v['bonus'],$v['fim'],$v['resumo']]),
            'ensaiar' => $this->sql('UPDATE agb_mecanismo_versao SET analista=?,ensaio=? WHERE id=UNHEX(?)',
                [$ator,json_encode(Ensaio::executar($v['teto'],$v['bonus'],$agora),JSON_THROW_ON_ERROR),$versao]),
            'aprovar' => $this->sql('UPDATE agb_mecanismo_versao SET aprovador=?,assinatura=UNHEX(?),parecer=? WHERE id=UNHEX(?)',
                [$ator,$assinatura,$motivo,$versao]),
            default => $this->sql('UPDATE agb_mecanismo_vigente SET ativa=UNHEX(?),anterior=UNHEX(?),revisao=revisao+1 WHERE id=1',
                [$versao,$anterior]),
        };
        $this->sql('INSERT INTO agb_mecanismo_evento (ator,acao,versao,anterior,decisao,memoria,motivo)
            VALUES (?,?,UNHEX(?),UNHEX(?),UNHEX(?),?,?)',
            [$ator,$operacao,$versao,$anterior,$decisao->id,$motor->memoria($decisao,$fatos),$motivo]);
        return ['versao'=>$versao,'decisao'=>$decisao->id];
    }
}
