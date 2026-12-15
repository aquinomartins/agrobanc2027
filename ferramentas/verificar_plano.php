<?php
declare(strict_types=1);
// Executar fora do servidor web. Os exemplos numéricos são verificações do caderno de projeto.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
set_error_handler(static function (int $n, string $s): never { throw new RuntimeException($s); });
const RAIZ = __DIR__ . '/..';
function ler(string $arquivo): array {
    return json_decode(file_get_contents(RAIZ . '/' . $arquivo), true, 512, JSON_THROW_ON_ERROR);
}
function exigir(bool $ok, string $erro): void {
    if (!$ok) { throw new RuntimeException($erro); }
}
function iguais(array $a, array $b): bool {
    sort($a);
    sort($b);
    return $a === $b;
}
function cobertura(array $mapa, array $db): void {
    $nomes = array_merge(array_column($db['permissoes'], 'acao'), [
        'Trocar um card','Reprocessar aviso','Ativar versão agendada','Consolidar indicadores',
        'Fechar compra coletiva','Expirar ou suspender oferta'
    ]);
    $ids = array_column($db['decisoes'], 'id');
    exigir($mapa['controle_comum'] === 'D01' && iguais($nomes,array_keys($mapa['acoes'])), 'Mapa de ações divergente.');
    $vistos = [];
    foreach ($mapa['acoes'] as $acao => $grupo) {
        exigir(count($grupo)>0 && !array_diff($grupo,$ids), "Decisões inválidas em $acao.");
        $vistos = array_merge($vistos, $grupo);
    }
    exigir(iguais(array_unique($vistos),$ids), 'Decisões sem cobertura.');
}
try {
    $db=ler('plano/escopo.json');
    $progresso=ler('progresso.json')['registros'];
    $mapa=ler('plano/acoes.json');
    $dados=ler('plano/cenarios.json');
    $grupos=[];
    foreach (['itens'=>174,'adicionais'=>20,'testes'=>38,'etapas'=>17,'decisoes'=>14,'formulas'=>16] as $k=>$n) {
        $grupos[$k]=array_column($db[$k], null, 'id');
        exigir(count($grupos[$k])===$n && count($db[$k])===$n, "Quantidade ou IDs de $k.");
    }
    exigir(count($db['permissoes'])===24 && count($db['indicadores'])===22, 'Matriz incompleta.');
    $anteriores=$usados=[];
    $i=0;
    foreach ($grupos['etapas'] as $id=>$etapa) {
        exigir($id===sprintf('E%02d',$i++), "Ordem de $id.");
        $texto=file_get_contents(RAIZ.'/plano/etapas/'.$id.'.md');
        foreach (['itens','adicionais','testes'] as $tipo) {
            foreach ($etapa[$tipo] as $ref) {
                exigir(!isset($usados[$ref]) && $grupos[$tipo][$ref]['etapa']===$id, "Atribuição de $ref.");
                exigir(str_contains($texto,$ref), "Falta $ref no caderno de $id.");
                $usados[$ref]=true;
                $registro=$progresso[$ref];
                $e=$registro['estado'];
                exigir($registro['etapa']===$id && in_array($e,['previsto','em_curso','feito_no_codigo','verificado_localmente','pendente_externo','aceito','bloqueado','condicional'],true), "Estado de $ref.");
                if (in_array($e,['aceito','verificado_localmente'],true)) { exigir(trim($registro['evidencia'])!=='', "Evidência de $ref."); }
                if (in_array($e,['bloqueado','pendente_externo'],true)) { exigir(trim($registro['nota'])!=='', "Nota de $ref."); }
                if ($tipo==='itens') {
                    foreach ($grupos[$tipo][$ref]['dependencias'] as $dep) {
                        exigir(isset($anteriores[$dep]),"Dependência de $ref fora de ordem.");
                        if ($e==='aceito') { exigir($progresso[$dep]['estado']==='aceito',"Aceite antecipado de $ref."); }
                    }
                    $anteriores[$ref]=true;
                }
                if ($tipo==='testes') { exigir(!array_diff($grupos[$tipo][$ref]['itens'],array_keys($anteriores)), "Teste $ref prematuro."); }
            }
        }
    }
    exigir(count($usados)===232 && iguais(array_keys($usados),array_keys($progresso)), 'Cobertura do progresso incompleta.');
    $marcos=array_count_values(array_column($db['itens'],'marco'));
    foreach (['Ensaio'=>75,'Piloto'=>71,'Evolução'=>19,'Condicional'=>9] as $fase=>$n) { exigir($marcos[$fase]===$n, "Contagem de $fase."); }
    foreach ($db['formulas'] as $f) { exigir(!array_diff(explode(', ',$f['decisao']),array_keys($grupos['decisoes'])),'Decisão desconhecida.'); }
    cobertura($mapa,$db);
    foreach ([null,[],['D99']] as $valor) {
        $copia=$mapa;
        if ($valor===null) { unset($copia['acoes']['Trocar um card']); }
        else { $copia['acoes']['Trocar um card']=$valor; }
        try { cobertura($copia,$db); } catch (RuntimeException $e) { continue; }
        throw new RuntimeException('Uma ação inválida foi aceita.');
    }
    $ofertas=array_column($dados['ofertas'],null,'id');
    foreach ($dados['cenarios'] as $c) {
        exigir(!array_diff($c['ids']??[],array_keys($ofertas)),'Oferta de teste ausente.');
        if (isset($c['parDepois'])) {
            $fixo=2-$c['trocar'];
            exigir($c['parDepois'][$fixo]===$c['parAntes'][$fixo] && $c['parDepois'][1-$fixo]!==$c['parAntes'][1-$fixo],'Troca incorreta.');
            if (isset($c['favorito'])) { exigir($c['favorito']===$c['favoritoDepois'],'Favorito perdido.'); }
        }
        $pares=isset($c['economia']) ? [array_merge($c,['par'=>$c['parDepois']??$c['ids']])] : ($c['esperado']??[]);
        foreach ($pares as $v) {
            [$a,$b]=array_map(fn($id)=>$ofertas[$id]['preco'],$v['par']);
            $maior=max($a,$b);
            $delta=abs($a-$b);
            $decimos=intdiv(2000*$delta+$maior,2*$maior);
            $pct=intdiv($decimos,10).($decimos%10 ? ','.($decimos%10) : '').'%';
            exigir($delta===$v['economia'] && $pct===$v['percentualAbaixo'],'Diferença de preço ou percentual incorreto.');
        }
        foreach ($c['segundaPorTetoEmPontosBase']??[] as $teto=>$esp) {
            $p=$ofertas['pera_rita']['preco'];
            exigir((($ofertas['pera_ana']['preco']-$p)*10000 <= $p*$teto ? 'pera_ana' : 'pera_joao')===$esp,'Teto de antecipação incorreto.');
        }
        foreach ($c['pacotes']??[] as $pacote) {
            $q=$pacote['quantidadeG'];
            $num=intdiv($c['necessidadeG']+$q-1,$q);
            exigir($num===$pacote['necessarios'] && $num*$pacote['preco']===$pacote['total'] && $pacote['preco']*1000===$pacote['precoPorKg']*$q,'Conversão de pacote incorreta.');
        }
    }
    $e= $dados['economia'];
    $m=intdiv($e['precoPorPedido']*$e['comissaoEmPontosBase']+5000,10000)-$e['custoVariavelPorPedido'];
    $fixo=$e['custoFixo']+$e['outrosCustosVariaveis'];
    $b=$e['B'];
    foreach ([$e['A'],$b,...array_map(fn($v)=>array_replace($b,$v),$e['variantesB'])] as $v) {
        exigir($v['cumpridos']===$v['confirmados']-$v['cancelados'] && $v['resultado']===$v['cumpridos']*($m-$v['bonus'])-$fixo,'Cenário econômico inválido.');
    }
    $meta=$fixo+max(0,$e['A']['resultado']);
    $u=$m-$b['bonus'];
    exigir(intdiv($meta+$u-1,$u)===$b['volumeMinimo'] && intdiv($e['verba'],$b['bonus'])===$b['volumeCoberto'],'Limite de volume.');
    exigir(intdiv(min($e['verba'],$b['cumpridos']*$m-$meta),$b['cumpridos'])===$b['bonusMaximoPorPedido'],'Limite de incentivo.');
    echo "OK · 17 etapas, 174 itens, 20 verificações adicionais e 38 cenários especificados.\n";
    echo "OK · 30 ações, 14 decisões, 16 fórmulas, 24 permissões e 22 indicadores. Três casos inválidos recusados.\n";
    echo "OK · Exemplos de troca, comparação, desembolso e incentivo. Esta conferência valida o plano, sem homologar a aplicação.\n";
} catch (Throwable $e) {
    fwrite(STDERR,'Falha no plano. '.$e->getMessage()."\n"); exit(1);
}
