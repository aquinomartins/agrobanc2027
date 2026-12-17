<?php
declare(strict_types=1);

configEnsaio('Contas',$cfgDemoConta);
configEnsaio('Feira',$cfgDemoFeira);
$pdo->exec('USE ensaio_ficticio');
try {
    $apoio = $op;
    $bancaCaixa = ['banca'=>$ritaE07];
    contaHttp($contaA,'avisosProcessar',[],403);
    contaHttp($auditoriaE081,'avisosOperacao',[],403);
    contaHttp($atendenteAna,'avisosListar',$bancaCaixa,403);
    contaHttp($atendenteAna,'resultadosBanca',$bancaCaixa,403);
    $r = $pdo->prepare('SELECT HEX(l.produto_id) AS produto,HEX(b.regiao) AS regiao
        FROM agb_oferta o JOIN agb_lote l ON l.id=o.lote_id JOIN agb_banca_perfil b ON b.banca=o.banca_id
        WHERE o.id=UNHEX(?)');
    $r->execute([$ofertaE07]);
    $escolha = $r->fetch(PDO::FETCH_ASSOC);
    $pref = contaHttp($contaA,'regiaoPreferida',['regiao'=>$escolha['regiao']]);
    conferir($pref['regiao'] === $escolha['regiao'],'região escolhida persistida');
    $abertos = contaHttp($contaA,'alertaSalvar',$escolha+['tipo'=>'disponibilidade'])['alertas'];
    $disponibilidade = $abertos[0]['id'];
    $limites = contaHttp($contaA,'alertaSalvar',$escolha+['tipo'=>'preco','teto'=>1])['alertas'];
    $preco = array_column($limites,'id','tipo')['preco'];
    contaHttp($contaB,'alertaEstado',['id'=>$disponibilidade,'estado'=>'pausado'],404);

    $pedidoAviso = confirmarE072($contaA,revisarE072($contaA,$ofertaE07));
    $pdo->prepare("UPDATE agb_evento_pedido SET criado=UTC_TIMESTAMP()-INTERVAL 36 MINUTE WHERE pedido=UNHEX(?)")
        ->execute([$pedidoAviso['pedido']]);
    conferir(!contaHttp($contaA,'avisosListar')['avisos'],'pedido confirmado sem executar o processador');
    $agenda = contaHttp($atendenteRita,'agendaBanca',$bancaCaixa);
    conferir(in_array($pedidoAviso['pedido'],array_column($agenda['retiradas'],'pedido'),true),'pedido entra na agenda antes do cron');
    $janelas = array_map(fn($p) => $p['termos']['retirada'],$agenda['retiradas']);
    $ordenadas = $janelas;
    sort($ordenadas);
    conferir($ordenadas === $janelas,'agenda ordenada pela janela dos termos aceitos');
    $atraso = contaHttp($apoio,'avisosOperacao');
    conferir((int)$atraso['fila']['atrasados']>=1,'atraso superior a meia hora visível');

    $pdo->beginTransaction();
    try {
        $pdo->query('SELECT id FROM agb_rotina_aviso WHERE id=1 FOR UPDATE')->fetchColumn();
        conferir(contaHttp($apoio,'avisosProcessar')['ocupado'],'segunda conexão não assume a rotina ocupada');
    } finally {
        $pdo->rollBack();
    }
    $intencaoAviso = $pedidoAviso['intencao'];
    $pdo->exec("CREATE TRIGGER falha_aviso BEFORE INSERT ON agb_aviso FOR EACH ROW
        BEGIN IF NEW.recurso=UNHEX('$intencaoAviso') AND NEW.escopo='banca' THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='aviso ensaio';
        END IF; END");
    try {
        $lote = contaHttp($apoio,'avisosProcessar');
        conferir($lote['falhas']===1 && $lote['alertas']===1,'falha do aviso não impede outros eventos nem alerta escolhido');
        $q = $pdo->prepare('SELECT COUNT(*) FROM agb_aviso WHERE recurso=UNHEX(?)');
        $q->execute([$intencaoAviso]);
        conferir($q->fetchColumn()===0,'falha no segundo destino reverte o primeiro aviso');
        conferir($lerSaldo() === [20,1],'falha do aviso mantém o pedido e estoque');
    } finally {
        $pdo->exec('DROP TRIGGER falha_aviso');
    }
    $filaRetry = contaHttp($apoio,'avisosOperacao')['fila'];
    conferir((int)$filaRetry['emReenvio']===1,'falha recuperável aparece na operação');
    $pdo->exec('UPDATE agb_evento_pedido SET adiamento=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE tentativas>0');
    $lote = contaHttp($apoio,'avisosProcessar');
    conferir($lote['tratados']>=1 && $lote['falhas']===0,'reenvio depois do adiamento');
    $q->execute([$intencaoAviso]);
    conferir($q->fetchColumn()===2,'um aviso para cada lado do pedido');
    $pdo->exec('UPDATE agb_alerta SET verificada=UTC_TIMESTAMP()-INTERVAL 16 MINUTE');
    contaHttp($apoio,'avisosProcessar');
    $q->execute([$intencaoAviso]);
    conferir($q->fetchColumn()===2,'processamento repetido sem duplicação');
    $caixa = contaHttp($contaA,'avisosListar')['avisos'];
    $alerta = array_values(array_filter($caixa,fn($a)=>str_starts_with($a['tipo'],'alerta_')));
    conferir(count($alerta)===1 && $alerta[0]['tipo']==='alerta_disponibilidade','alerta por revisão uma vez e teto de preço respeitado');
    $aviso = $alerta[0]['id'];
    contaHttp($contaB,'avisoLer',['id'=>$aviso],404);
    contaHttp($contaA,'avisoLer',['id'=>$aviso]);
    $caixaLida = array_column(contaHttp($contaA,'avisosListar')['avisos'],null,'id');
    conferir($caixaLida[$aviso]['lido'] !== null,'titular marca leitura');
    contaHttp($contaA,'alertaEstado',['id'=>$disponibilidade,'estado'=>'pausado']);
    conferir(!in_array($aviso,array_column(contaHttp($contaA,'avisosListar')['avisos'],'id'),true),'pausa suprime aviso de oferta');
    contaHttp($contaA,'alertaEstado',['id'=>$disponibilidade,'estado'=>'ativo']);
    $pdo->prepare('UPDATE agb_aviso SET expira=UTC_TIMESTAMP()-INTERVAL 1 SECOND WHERE id=UNHEX(?)')->execute([$aviso]);
    contaHttp($contaA,'avisoLer',['id'=>$aviso],404);
    contaHttp($contaA,'alertaEstado',['id'=>$preco,'estado'=>'encerrado']);
    conferir(count(contaHttp($contaA,'alertasListar')['alertas'])===1,'descadastro encerra a preferência');

    $canceladoE082 = passoRetirada($contaA,$pedidoAviso,'cancelar');
    conferir($canceladoE082['fase']==='cancelado' && $lerSaldo()===[20,0]
        && !in_array($pedidoAviso['pedido'],array_column(contaHttp($atendenteRita,'agendaBanca',$bancaCaixa)['retiradas'],'pedido'),true),
        'cancelado sai da preparação com histórico preservado');
    $evento = apiFeira($navegacao,'?q=acai&semAcucar=1')['dados']['pares'][0];
    conferir(in_array($ritaE07,array_column($evento['itens'],'banca'),true),'a exposição do ensaio inclui a banca Rita');
    foreach ($evento['itens'] as $indice => $item) {
        if ($item['banca'] === $ritaE07) {
            foreach (['visivel','abrir'] as $tipoEvento) {
                apiFeira($navegacao,'',204,['id'=>$evento['id'],'posicao'=>$indice+1,'evento'=>$tipoEvento]);
            }
        }
    }
    $periodoAviso = ['inicio'=>$dataIndicadorE073,'fim'=>$dataIndicadorE073];
    $resumo = contaHttp($atendenteRita,'resultadosBanca',$periodoAviso+$bancaCaixa)['produtos'];
    $acaiAviso = array_column($resumo,null,'produto')[$escolha['produto']];
    conferir($acaiAviso['primeira']+$acaiAviso['segunda']>=1 && $acaiAviso['aberturas']>=1 && $acaiAviso['perdas']===20
        && $acaiAviso['estornados']===2 && $acaiAviso['cumpridos']===0,'banca vê exposição, perda e resultados de seus pedidos: ' . json_encode(array_diff_key($acaiAviso,['nome'=>true,'produto'=>true])));
    $meus = contaHttp($contaA,'resultadosComprador',$periodoAviso)['resultado'];
    conferir($meus['confirmados']>=1 && $meus['cancelados']>=1,'comprador recebe só seu resumo');

    $nomeProduto = $pdo->prepare('SELECT nome FROM agb_produto WHERE id=UNHEX(?)');
    $nomeProduto->execute([$escolha['produto']]);
    $buscaOperacao = '?'.http_build_query(['regiao'=>$escolha['regiao'],'q'=>$nomeProduto->fetchColumn()]);
    apiFeira($navegacao,$buscaOperacao);
    $saldosBusca = $pdo->prepare('SELECT e.lote,e.saldo,e.comprometido FROM agb_estoque e
        JOIN agb_lote l ON l.id=e.lote WHERE l.produto_id=UNHEX(?)');
    $saldosBusca->execute([$escolha['produto']]);
    $estoqueBusca = $saldosBusca->fetchAll(PDO::FETCH_ASSOC);
    $mudarSaldoBusca = $pdo->prepare('UPDATE agb_estoque SET saldo=? WHERE lote=?');
    try {
        foreach ($estoqueBusca as $estoque) $mudarSaldoBusca->execute([$estoque['comprometido'],$estoque['lote']]);
        apiFeira($navegacao,$buscaOperacao);
    } finally {
        foreach ($estoqueBusca as $estoque) $mudarSaldoBusca->execute([$estoque['saldo'],$estoque['lote']]);
    }
    $ofertasAtivas = $pdo->query('SELECT oferta_id FROM agb_publicacao WHERE liberada=1')->fetchAll(PDO::FETCH_COLUMN);
    $pdo->exec('UPDATE agb_publicacao SET liberada=0');
    try {
        apiFeira($navegacao,$buscaOperacao);
    } finally {
        $liberar = $pdo->prepare('UPDATE agb_publicacao SET liberada=1 WHERE oferta_id=?');
        foreach ($ofertasAtivas as $idLiberado) $liberar->execute([$idLiberado]);
    }
    contaHttp($contaA,'resultadosOperacao',$periodoAviso,403);
    contaHttp($apoio,'resultadosOperacao',$periodoAviso,403);
    $relatorio = contaHttp($auditoriaE081,'resultadosOperacao',$periodoAviso+['custos'=>[
        'hospedagem'=>1000,'arquivos'=>200,'avisos'=>0,'suporte'=>50,'teto'=>1200,
    ]]);
    $lacuna = $relatorio['abastecimento'][0];
    conferir((int)$lacuna['zero']>=2 && (int)$lacuna['uma']+(int)$lacuna['varias']>=1 && (int)$lacuna['semEstoque']===1,
        'consultas regionalizadas separam falta de estoque, ausência de anúncio e opções disponíveis');
    conferir($relatorio['participacao']['elegiveis']>0 && $relatorio['resultado']['estornados']>=2
        && array_sum(array_column($relatorio['recortes'],'perdas'))>=20,'participação, estornos e perdas por recorte');
    conferir($relatorio['custos']['total']===1250 && $relatorio['custos']['acimaDoTeto']
        && ($relatorio['custos']['porCompra']===null)===($relatorio['resultado']['cumpridos']===0),'custo e teto com denominador válido');
    conferir(!str_contains(json_encode($relatorio,JSON_THROW_ON_ERROR),'@example.invalid'),'relatório contém agregados públicos e nenhum e-mail');
    processo([PHP_BINARY,'-d',"pdo_mysql.default_socket=$lab/m.sock","$lab/publico-privado/Avisos/executar.php"]);
    conferir($pdo->query('SELECT COUNT(*) FROM agb_evento_pedido WHERE processado IS NULL')->fetchColumn()===0,'executor privado pelo CLI conclui a fila');
    echo "OK · E08.2 HTTPS · alertas, fila concorrente, atraso, rollback, reprocessamento, agenda e indicadores próprios.\n";
} finally {
    configEnsaio('Contas',$cfgConta);
    configEnsaio('Feira',$leitura);
    $pdo->exec('USE ensaio');
}
