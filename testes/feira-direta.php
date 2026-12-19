<?php
declare(strict_types=1);

$loginDireta = ['email'=>'produtora-direta@example.invalid','senha'=>chaveCatalogo()];
$donaDireta = entrarAtendimento($loginDireta,'Feira direta');
$inicioDireta = contaHttp($donaDireta,'estado');
$bancaDireta = $inicioDireta['bancaPropria'];
conferir($inicioDireta['nome']==='Feira direta' && $inicioDireta['espaco']==='comprador' && !$inicioDireta['operador']
    && $inicioDireta['bancas'][0]['id']===$bancaDireta && $inicioDireta['bancas'][0]['papel']==='titular',
    'cadastro conectado e banca do titular sem elevação');
$perfilDireta = contaHttp($donaDireta,'dadosPublicacao');
conferir($perfilDireta['perfil']['nome']==='Feira direta' && $perfilDireta['perfil']['estado']==='habilitada',
    'banca pré-configurada com o nome da conta');
conferir(isset($donaDireta['lembranca']), 'login envia a credencial do dispositivo por cookie');
$reabertaDireta = ['lembranca'=>$donaDireta['lembranca']];
$pdo->prepare('UPDATE agb_dispositivo SET visto=UTC_TIMESTAMP()-INTERVAL 32 MINUTE,criado=UTC_TIMESTAMP()-INTERVAL 13 HOUR
    WHERE id=?')->execute([$inicioDireta['dispositivos'][0]['id']]);
$reabertoDireta = contaHttp($reabertaDireta,'estado',[],200,['lembrar'=>true]);
conferir($reabertoDireta['bancaPropria']===$bancaDireta && count($reabertoDireta['dispositivos'])===1,
    'reabertura sem cookie de sessão restaura o mesmo dispositivo e a mesma banca');
$cookieDireta = $reabertaDireta['lembranca'];
contaHttp($reabertaDireta,'sair',[],200,['lembrar'=>true]);
$revogadaDireta = ['lembranca'=>$cookieDireta];
conferir(!isset(contaHttp($revogadaDireta,'estado',[],200,['lembrar'=>true])['nome']),'sair impede a restauração');
contaHttp($reabertaDireta,'entrar',$loginDireta);

$lojaVizinhaDireta = entrarAtendimento(['email'=>'vizinha-direta@example.invalid','senha'=>chaveCatalogo()],'Vizinha de ensaio');
$compradorDireta = entrarAtendimento(['email'=>'comprador-direta@example.invalid','senha'=>chaveCatalogo()],'Comprador de ensaio');
$prazoDireta = new DateTimeImmutable('+2 days',new DateTimeZone('America/Sao_Paulo'));
$publicarDireta = ['nomeProduto'=>'Alface do ensaio direto','unidade'=>'g','saldo'=>3,'conteudo'=>500,
    'preco'=>'5,90','ponto'=>'Portão público do ensaio','localidade'=>'São Sebastião, DF',
    'inicio'=>$prazoDireta->format('Y-m-d\TH:i'),'fim'=>$prazoDireta->modify('+2 hours')->format('Y-m-d\TH:i'),
    'limite'=>$prazoDireta->format('Y-m-d\TH:i'),'modalidade'=>'retirada','chaveEnvio'=>chaveCatalogo(),
    'arquivo'=>base64_encode(file_get_contents(__DIR__ . '/recursos/ovos.webp'))];
$semSessaoDireta = [];
contaHttp($semSessaoDireta,'estado');
contaHttp($semSessaoDireta,'publicarProduto',$publicarDireta,401);
contaHttp($reabertaDireta,'publicarProduto',$publicarDireta,403,['csrf'=>'inválido']);
contaHttp($reabertaDireta,'publicarProduto',['nomeProduto'=>'Publicação revertida','saldo'=>0]+$publicarDireta,422);
conferir($pdo->query("SELECT COUNT(*) FROM agb_produto WHERE nome='Publicação revertida'")->fetchColumn()===0,
    'falha da publicação reverte o produto novo');
$pdo->exec('REVOKE UPDATE (regiao) ON ensaio.agb_banca_perfil FROM contas@localhost');
try {
    contaHttp($reabertaDireta,'publicarProduto',$publicarDireta,503,['erro'=>'publicacaoPermissoes']);
    conferir($pdo->query("SELECT COUNT(*) FROM agb_produto WHERE nome='Alface do ensaio direto'")->fetchColumn()===0,
        'falta de privilégio reverte a publicação');
    conferir((bool)preg_match('/Agrobanc contas [a-f0-9]{24} PDOException publicarProduto mysql=1143/',file_get_contents("$lab/api.log")),
        'referência do erro de privilégio no log do PHP');
} finally {
    $pdo->exec('GRANT UPDATE (regiao) ON ensaio.agb_banca_perfil TO contas@localhost');
}
$anuncioDireta = contaHttp($reabertaDireta,'publicarProduto',$publicarDireta);
conferir($anuncioDireta['banca']===$bancaDireta && $anuncioDireta==contaHttp($reabertaDireta,'publicarProduto',$publicarDireta),
    'foto, produto, lote e anúncio idempotentes em uma requisição');
contaHttp($reabertaDireta,'publicarProduto',['preco'=>'9,00']+$publicarDireta,409);
$anuncioVizinhoDireta = contaHttp($lojaVizinhaDireta,'publicarProduto',['preco'=>'4,90']+$publicarDireta);
$registrosDireta = $pdo->prepare('SELECT COUNT(*) FROM agb_publicacao WHERE oferta_id IN (UNHEX(?),UNHEX(?)) AND liberada=1');
$registrosDireta->execute([$anuncioDireta['id'],$anuncioVizinhoDireta['id']]);
conferir($registrosDireta->fetchColumn()===2,'produto livre já está publicado em duas bancas');

$visitanteDireta = [];
$prateleiraDireta = apiFeira($visitanteDireta,'?q=Alface+do+ensaio+direto')['dados']['pares'];
conferir(count($prateleiraDireta)===1 && count($prateleiraDireta[0]['itens'])===2 && $prateleiraDireta[0]['trocas']===[]
    && $prateleiraDireta[0]['itens'][0]['categoria']==='Frutas e hortaliças','produto novo agrupado e comparado por duas bancas');
$idCategoriaDireta = $prateleiraDireta[0]['itens'][0]['categoria_id'];
conferir(str_contains(paginaFeira('?categoria='.$idCategoriaDireta),'Alface do ensaio direto'),'filtro de categoria renderiza o produto');
$idOutrosDireta = array_column($perfilDireta['categorias'],'id','nome')['Outros por peso'];
conferir(!str_contains(paginaFeira('?categoria='.$idOutrosDireta),'Alface do ensaio direto'),'categoria diferente exclui o produto');
$produtoDireta = $prateleiraDireta[0]['itens'][0]['produto'];
$perfilDaBancaDireta = ['espaco'=>'vendedor','banca'=>$bancaDireta];
contaHttp($reabertaDireta,'perfil',$perfilDaBancaDireta);
$classificacaoDireta = ['produto'=>$produtoDireta,'categoria'=>$idOutrosDireta,'banca'=>$bancaDireta];
mudarCatalogo($compradorDireta,'classificarProduto',$classificacaoDireta,403);
mudarCatalogo($reabertaDireta,'classificarProduto',$classificacaoDireta);
$filtradaDireta = apiFeira($visitanteDireta,'?categoria='.$idOutrosDireta)['dados']['pares'];
conferir(count($filtradaDireta)===1 && array_column($filtradaDireta[0]['itens'],'id')===[$anuncioDireta['id']],
    'classificação manual altera somente a categoria da própria banca');

$outraLojaDireta = entrarAtendimento(['email'=>'terceira-direta@example.invalid','senha'=>chaveCatalogo()],'Terceira banca de ensaio');
$alternativaDireta = contaHttp($outraLojaDireta,'publicarProduto',['preco'=>'9,90','conteudo'=>750]+$publicarDireta);
$comparacaoDireta = apiFeira($visitanteDireta,'?q=Alface+do+ensaio+direto&ordem=preco')['dados']['pares'][0];
conferir(count($comparacaoDireta['itens'])===2 && $comparacaoDireta['trocas']===[1,2],
    'a terceira banca acrescenta troca às ofertas recém-publicadas');
$trocaDireta = apiFeira($visitanteDireta,'',200,intencaoTroca($comparacaoDireta,2))['dados'];
conferir($trocaDireta['resultado']==='trocada' && $trocaDireta['par']['itens'][0]===$comparacaoDireta['itens'][0]
    && $trocaDireta['par']['itens'][1]['id']===$alternativaDireta['id'], 'troca de oferta nova mantém o primeiro cartão');

$canalDireta = contaHttp($compradorDireta,'conversaAbrir',['oferta'=>$anuncioDireta['id']]);
conferir((bool)$canalDireta['id'],'comprador abre negociação da oferta publicada');
$pedidoDireta = confirmarE072($compradorDireta,revisarE072($compradorDireta,$anuncioDireta['id']));
conferir($pedidoDireta['termos']['banca']===$bancaDireta && $pedidoDireta['termos']['total']===590,'comprador fecha o pedido');
echo "OK · Feira direta HTTPS · cadastro conectado, retomada, saída, publicação própria, categorias, comparação, conversa e compra.\n";
