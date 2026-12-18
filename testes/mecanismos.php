<?php
declare(strict_types=1);

use Agrobanc\Nucleo\{Motor, Politica, Tipo};

$pdo->exec('DELETE FROM agb_limite');
$autorE09 = postoSuporte($pdo,$lab,'autor-e09@example.invalid','mecanismo_autor');
$analistaE09 = postoSuporte($pdo,$lab,'analista-e09@example.invalid','mecanismo_analista');
$revisorE09 = postoSuporte($pdo,$lab,'revisor-e09@example.invalid','mecanismo_aprovador');
$operadorE09 = postoSuporte($pdo,$lab,'operador-e09@example.invalid','mecanismo_operador');
$auditorE09 = postoSuporte($pdo,$lab,'auditor-e09@example.invalid','auditoria');
contaHttp($autorE09,'mecanismoPainel',[],403,['erro'=>'homologacao']);
configEnsaio('Contas',$cfgConta+['mecanismos_homologacao'=>true]);
try {
    contaHttp($estranho,'mecanismoPainel',[],401);
    contaHttp($compradoraAuditoria,'mecanismoPainel',[],403);
    $motivoE09 = ['motivo'=>'Conferência de homologação.'];
    $entradaE09 = ['teto'=>400,'bonus'=>110,'dias'=>7];
    contaHttp($autorE09,'mecanismoCriar',['teto'=>10001]+$entradaE09,422);
    contaHttp($autorE09,'mecanismoCriar',['formula'=>'expressão livre']+$entradaE09,422);
    contaHttp($revisorE09,'mecanismoCriar',$entradaE09,403);
    $rascunhoE09 = contaHttp($autorE09,'mecanismoCriar',$entradaE09);
    $versaoE09 = ['id'=>$rascunhoE09['versao']];
    $revisaoE09 = ['revisao'=>contaHttp($operadorE09,'mecanismoPainel')['ponteiro']['revisao']];
    contaHttp($autorE09,'mecanismoAprovar',$versaoE09+$motivoE09,403);
    contaHttp($revisorE09,'mecanismoAprovar',$versaoE09+$motivoE09,409,['erro'=>'versaoInvalida']);
    contaHttp($operadorE09,'mecanismoAtivar',$versaoE09+$motivoE09+$revisaoE09,409,['erro'=>'versaoInvalida']);
    contaHttp($analistaE09,'mecanismoEnsaiar',$versaoE09);
    $simuladoE09 = contaHttp($revisorE09,'mecanismoVerEnsaio',$versaoE09);
    conferir($simuladoE09['ensaio']['D05']['valores']['ordem']===['menor','normal']
        && $simuladoE09['referencia']['D05']['valores']['ordem']===['menor','antecipada']
        && $simuladoE09['ensaio']['D08']['valores']['beneficio']===110
        && $simuladoE09['referencia']['D08']['valores']['beneficio']===0,'D05 e D08 ensaiados com dados fictícios e base comum');
    $aprovacaoE09 = contaHttp($revisorE09,'mecanismoAprovar',$versaoE09+$motivoE09);
    $parecerE09 = contaHttp($auditorE09,'mecanismoAuditar',['id'=>$aprovacaoE09['decisao']]);
    conferir($parecerE09['decisao']['contexto']['tipo']==='D13' && strlen($parecerE09['decisao']['valores']['assinatura'])===64,
        'aprovação D13 reproduzível com assinatura do conteúdo');
    $novaE09 = contaHttp($autorE09,'mecanismoCriar',['bonus'=>111]+$entradaE09);
    contaHttp($operadorE09,'mecanismoAtivar',['id'=>$novaE09['versao']]+$motivoE09+$revisaoE09,409,['erro'=>'versaoInvalida']);
    contaHttp($operadorE09,'mecanismoAtivar',$versaoE09+$motivoE09+$revisaoE09);
    contaHttp($operadorE09,'mecanismoAtivar',$versaoE09+$motivoE09+$revisaoE09,409,['erro'=>'alterado']);
    $vigenteE09 = contaHttp($auditorE09,'mecanismoSimularVigente');
    conferir($vigenteE09['versao']===$versaoE09['id'] && $vigenteE09['simulacao']['D08']['beneficio']===110,'simulador usa versão vigente');
    $pdo->prepare('UPDATE agb_mecanismo_versao SET bonus=111 WHERE id=UNHEX(?)')->execute([$versaoE09['id']]);
    try {
        contaHttp($auditorE09,'mecanismoSimularVigente',[],503,['erro'=>'versaoInvalida']);
    } finally {
        $pdo->prepare('UPDATE agb_mecanismo_versao SET bonus=110 WHERE id=UNHEX(?)')->execute([$versaoE09['id']]);
    }
    $revisaoE09 = ['revisao'=>contaHttp($operadorE09,'mecanismoPainel')['ponteiro']['revisao']];
    contaHttp($operadorE09,'mecanismoReverter',$motivoE09+$revisaoE09);
    $restauradoE09 = contaHttp($auditorE09,'mecanismoSimularVigente');
    conferir($restauradoE09['versao']===null && $restauradoE09['simulacao']['D08']['beneficio']===0,'retorno à referência');
    $revisaoE09 = ['revisao'=>contaHttp($operadorE09,'mecanismoPainel')['ponteiro']['revisao']];
    contaHttp($operadorE09,'mecanismoReverter',$motivoE09+$revisaoE09);
    $revisaoE09 = ['revisao'=>contaHttp($operadorE09,'mecanismoPainel')['ponteiro']['revisao']];
    contaHttp($operadorE09,'mecanismoPausar',$motivoE09+$revisaoE09);
    conferir(contaHttp($auditorE09,'mecanismoSimularVigente')['versao']===null,'pausa restabelece a referência');
    conferir(contaHttp($compradoraAuditoria,'pedidoConsultar',['id'=>$pedidoAuditoria['intencao']])['termos']===$pedidoAuditoria['termos'],
        'intervenção preserva os termos aceitos');

    $motorE09 = new Motor([new Politica('mecanismos_homologacao',0,253402300799,0,0)]);
    $agoraE09 = new DateTimeImmutable('@1800000000');
    $fatosE09 = ['ator'=>'revisor','autor'=>'revisor','papel'=>'mecanismo_aprovador','operacao'=>'aprovar','versao'=>'candidata',
        'homologacao'=>true,'elevado'=>true,'fim'=>1800003600,'conteudoIntegro'=>true,'ensaiada'=>true,'ensaioValido'=>true,'aprovador'=>null];
    conferir($motorE09->pedir(Tipo::Politica,'revisor','mecanismos_homologacao',1,$agoraE09,$fatosE09)->motivo==='autoaprovacao',
        'D13 recusa a função alterada quando a conta também é autora');
    conferir($motorE09->pedir(Tipo::Politica,'revisor','mecanismos_homologacao',1,$agoraE09,
        ['fim'=>1800000000,'autor'=>'outra-conta']+$fatosE09)->motivo==='versaoInvalida','D13 recusa aprovação no instante de vencimento');
    echo "OK · E09.1 HTTPS · funções, duas decisões simuladas, aprovação vinculada, ativação, integridade, pausa e retorno.\n";
} finally {
    configEnsaio('Contas',$cfgConta);
}
