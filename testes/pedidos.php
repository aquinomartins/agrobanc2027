<?php
declare(strict_types=1);

use Agrobanc\Nucleo\Motor;

function revisarE072(array &$cliente, string $oferta, array $extras = []): array
{
    return contaHttp($cliente,'pedidoRevisar',$extras + [
        'oferta'=>$oferta,'revisao'=>1,'pacotes'=>1,'modalidade'=>'retirada','chave'=>bin2hex(random_bytes(16)),
    ]);
}

function confirmarE072(array &$sessao, array $intencao, int $status = 200, array $extras = []): array
{
    return contaHttp($sessao,'pedidoConfirmar',$extras + ['id'=>$intencao['intencao'],'resumo'=>$intencao['resumo']],$status);
}

$pdo->prepare('INSERT INTO agb_venda_direta VALUES (UNHEX(?),2)')->execute([$oferta]);
$visitaAuditada = [];
$parAuditado = apiFeira($visitaAuditada,'?q=acai&ordem=preco')['dados']['pares'][0];
conferir(count($parAuditado['itens']) === 2 && in_array($oferta,array_column($parAuditado['itens'],'id'),true),
    'duas bancas no início da venda auditada');
$principalE072 = contaHttp($compradoraAuditoria,'pedidoRevisar',[
    'oferta'=>$oferta,'revisao'=>2,'pacotes'=>1,'modalidade'=>'retirada','par'=>$parAuditado['id'],'chave'=>bin2hex(random_bytes(16)),
],200,['cookieFeira'=>$visitaAuditada['cookie']]);
conferir($principalE072['termos']['comparacao'] === $parAuditado['id'], 'venda auditada veio da comparação');
$pedidoAuditoria = confirmarE072($compradoraAuditoria,$principalE072);
conferir($pedidoAuditoria['pedido'] !== null, 'pedido para auditoria no ambiente principal de teste');

configEnsaio('Contas',$cfgDemoConta);
configEnsaio('Feira',$cfgDemoFeira);
$pdo->exec('USE ensaio_ficticio');
try {
    $contaA = entrarAtendimento($loginE06);
    $contaB = entrarAtendimento($loginAna);
    $contaVisitante = [];
    contaHttp($contaVisitante,'estado');
    $parametros = ['oferta'=>$ofertaE07,'revisao'=>1,'pacotes'=>1,'modalidade'=>'retirada','chave'=>bin2hex(random_bytes(16))];
    contaHttp($contaVisitante,'pedidoRevisar',$parametros,401);
    contaHttp($contaA,'pedidoRevisar',$parametros,409);
    conferir($pdo->query('SELECT COUNT(*) FROM agb_pedido')->fetchColumn() === 0
        && (int)$pdo->query('SELECT SUM(comprometido) FROM agb_estoque')->fetchColumn() === 0, 'T13 cotação e contato deixam estoque livre');

    $loteE072 = e05DemoId('lote-acai-rita');
    $irmaE072 = strtoupper(bin2hex(random_bytes(16)));
    $pdo->prepare('INSERT INTO agb_oferta SELECT UNHEX(?),banca_id,lote_id FROM agb_oferta WHERE id=UNHEX(?)')->execute([$irmaE072,$ofertaE07]);
    $pdo->prepare('INSERT INTO agb_oferta_revisao SELECT UNHEX(?),revisao,preco_centavos,inicio_utc,fim_utc
        FROM agb_oferta_revisao WHERE oferta_id=UNHEX(?)')->execute([$irmaE072,$ofertaE07]);
    $pdo->prepare('INSERT INTO agb_oferta_termos SELECT UNHEX(?),revisao,banca,variedade,embalagem,acucar,ponto,ate,modalidade,capa,foto
        FROM agb_oferta_termos WHERE oferta=UNHEX(?)')->execute([$irmaE072,$ofertaE07]);
    $pdo->prepare('INSERT INTO agb_publicacao SELECT UNHEX(?),revisao,liberada,retirada_utc,saldo,minimo,recado
        FROM agb_publicacao WHERE oferta_id=UNHEX(?)')->execute([$irmaE072,$ofertaE07]);
    $aprovar = $pdo->prepare('INSERT INTO agb_venda_direta VALUES (UNHEX(?),1)');
    foreach ([$ofertaE07,$irmaE072,e05DemoId('oferta-pera-rita')] as $habilitada) {
        $aprovar->execute([$habilitada]);
    }
    $ajustar = $pdo->prepare('UPDATE agb_estoque SET saldo=? WHERE lote=UNHEX(?)');
    $ajustar->execute([1,$loteE072]);
    $navegacao = [];
    $selecao = apiFeira($navegacao,'?q=acai&preferencia=sabado')['dados']['pares'][0];
    $destacada = in_array($ofertaE07,array_column($selecao['itens'],'id'),true) ? $ofertaE07 : $irmaE072;
    conferir(in_array($destacada,array_column($selecao['itens'],'id'),true), 'lote selecionado no comparador');
    $parametros['oferta'] = $destacada;
    $parametros['par'] = $selecao['id'];
    $opcoes = ['cookieFeira'=>$navegacao['cookie']];
    $a = contaHttp($contaA,'pedidoRevisar',$parametros,200,$opcoes);
    conferir($a['termos']['comparacao'] === $selecao['id'] && $a['termos']['origem'] === 'comparacao', 'P03 origem validada na sessão');
    conferir($a === contaHttp($contaA,'pedidoRevisar',$parametros,200,$opcoes), 'recebe a mesma intenção após reenvio');
    contaHttp($contaA,'pedidoRevisar',['pacotes'=>2]+$parametros,409);
    confirmarE072($contaB,$a,404);
    confirmarE072($contaA,$a,409,['pacotes'=>2]);
    $b = revisarE072($contaB,$destacada === $irmaE072 ? $ofertaE07 : $irmaE072);

    $multi = curl_multi_init();
    $requisicoes = [];
    foreach ([[$contaA,$a],[$contaB,$b]] as [$cliente,$intencao]) {
        $req = curl_init("$origemConta/feira/acesso.php");
        curl_setopt_array($req, [CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_CAINFO=>"$lab/ca.crt",
            CURLOPT_TIMEOUT=>10,CURLOPT_HTTPHEADER=>['Origin: ' . $origemConta,'Content-Type: application/json',
                'Cookie: ' . $cliente['cookie'],'X-CSRF-Token: ' . $cliente['csrf']],
            CURLOPT_POSTFIELDS=>json_encode(['acao'=>'pedidoConfirmar','id'=>$intencao['intencao'],'resumo'=>$intencao['resumo']],JSON_THROW_ON_ERROR)]);
        curl_multi_add_handle($multi,$req);
        $requisicoes[] = [$req,$cliente,$intencao];
    }
    do {
        conferir(curl_multi_exec($multi,$ativas) === CURLM_OK,'T14 dois aceites concorrentes');
        if ($ativas) curl_multi_select($multi,0.1);
    } while ($ativas);
    $status = [];
    foreach ($requisicoes as [$req,$cliente,$intencao]) {
        $codigo = curl_getinfo($req,CURLINFO_RESPONSE_CODE);
        $status[] = $codigo;
        if ($codigo === 200) {
            $vencedora = $cliente;
            $aceita = $intencao;
            $pedidoE072 = json_decode(curl_multi_getcontent($req),true,24,JSON_THROW_ON_ERROR)['dados'];
        }
        curl_multi_remove_handle($multi,$req);
    }
    sort($status);
    conferir($status === [200,409], 'um compromisso para último pacote, respostas ' . implode(',',$status));
    conferir(confirmarE072($vencedora,$aceita) === $pedidoE072
        && contaHttp($vencedora,'pedidoConsultar',['id'=>$aceita['intencao']])['pedido'] === $pedidoE072['pedido'], 'T15 recuperação após perder resposta');
    confirmarE072($vencedora,$aceita,409,['resumo'=>str_repeat('a',64)]);
    $contagem = $pdo->query('SELECT (SELECT COUNT(*) FROM agb_pedido), (SELECT COUNT(*) FROM agb_compromisso),
        (SELECT COUNT(*) FROM agb_evento_pedido WHERE processado IS NULL)')->fetch(PDO::FETCH_NUM);
    conferir($contagem === [1,1,1], 'um pedido, um compromisso, um evento pendente');
    $saldo = $pdo->prepare('SELECT saldo,comprometido FROM agb_estoque WHERE lote=UNHEX(?)');
    $saldo->execute([$loteE072]);
    conferir($saldo->fetch(PDO::FETCH_ASSOC) === ['saldo'=>1,'comprometido'=>1], 'saldo físico preservado e livre igual a zero');
    $novaFeira = apiFeira($navegacao,'?q=acai')['dados'];
    conferir(!array_intersect([$ofertaE07,$irmaE072],array_merge(...array_map(fn($p)=>array_column($p['itens'],'id'),$novaFeira['pares']))),
        'ofertas irmãs deixam de aparecer com saldo livre zero');
    contaHttp($atendenteAna,'pedidoConsultar',['id'=>$aceita['intencao'],'banca'=>$anaE07],404);
    conferir(count(contaHttp($atendenteRita,'pedidosListar',['banca'=>$ritaE07])['pedidos']) === 1,'pedido na caixa da banca correta');
    $memoria = $pdo->query('SELECT LOWER(HEX(decisao)) decisao,memoria,LOWER(HEX(incentivo)) incentivo,memoria_incentivo FROM agb_pedido')->fetch();
    conferir(Motor::reproduzir($memoria['memoria'],$memoria['decisao'])->valores['total'] === 2300
        && Motor::reproduzir($memoria['memoria_incentivo'],$memoria['incentivo'])->valores['beneficio'] === 0,
        'D09 e política D08 sem campanha reproduzíveis');

    $peraE072 = e05DemoId('oferta-pera-rita');
    $revisar = revisarE072($contaA,$peraE072);
    $preco = $pdo->prepare('UPDATE agb_oferta_revisao SET preco_centavos=? WHERE oferta_id=UNHEX(?)');
    $preco->execute([2800,$peraE072]);
    $mudou = confirmarE072($contaA,$revisar,409);
    conferir($mudou['cotacao']['total'] === 2800 && $revisar['termos']['total'] === 2300, 'N11 termos diferentes exigem nova confirmação');
    $preco->execute([2300,$peraE072]);
    $revisar = revisarE072($contaA,$peraE072);
    $pdo->exec("CREATE TRIGGER falha_evento BEFORE INSERT ON agb_evento_pedido FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='falha de laboratório'");
    try {
        confirmarE072($contaA,$revisar,503);
        conferir($pdo->query('SELECT COUNT(*) FROM agb_pedido')->fetchColumn() === 1
            && $pdo->query('SELECT COUNT(*) FROM agb_compromisso')->fetchColumn() === 1
            && (int)$pdo->query('SELECT SUM(comprometido) FROM agb_estoque')->fetchColumn() === 1, 'falha do evento desfaz pedido e compromisso');
    } finally {
        $pdo->exec('DROP TRIGGER falha_evento');
    }
    confirmarE072($contaA,$revisar);
    $preco->execute([2800,$peraE072]);
    conferir(contaHttp($contaA,'pedidoConsultar',['id'=>$revisar['intencao']])['termos']['total'] === 2300,
        'termos aceitos não mudam quando a oferta é alterada');
    $preco->execute([2300,$peraE072]);
    $ajustar->execute([20,$loteE072]);
    echo "OK · E07.2 HTTPS · intenção, autenticação, origem, último pacote compartilhado, reenvio, termos, reversão e evento pendente.\n";
} finally {
    configEnsaio('Contas',$cfgConta);
    configEnsaio('Feira',$leitura);
    $pdo->exec('USE ensaio');
}
