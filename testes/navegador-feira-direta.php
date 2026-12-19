<?php
declare(strict_types=1);

driver("$sessao/cookie",null,'DELETE');
cdpConta('Emulation.setDeviceMetricsOverride',['width'=>390,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
abrirE06('index.php');
conferir(js("return !!document.querySelector('form.busca')"),'feira e conta no mesmo domínio');
js("document.querySelector('a.camera').click()");
aguardar(fn()=>js("return !document.querySelector('#entrar-publicacao').hidden"),'atalho da câmera pede a entrada inicial');
js("document.querySelector('#entrar-publicacao').click()");
aguardar(fn()=>js("return !!document.querySelector('[name=email]')"),'entrada pela câmera');
passoConta("await salvar('entrar',arguments[0],'')",[$loginDireta]);
aguardar(fn()=>js("return location.pathname.endsWith('publicar.php') && !document.querySelector('#publicacao').hidden"),
    'login retorna à publicação da própria banca');
cdpConta('Network.deleteCookies',['name'=>'__Host-agrobanc','url'=>$origemConta]);
$paginaPublicacao = "$lab/publico/feira/publicar.php";
$htmlPublicacao = file_get_contents($paginaPublicacao);
$paginaPublicacaoLegada = str_replace([
    '<script defer src="rede.js?v=1"></script>',
    '<a id="repetir-publicacao" href="">Tentar novamente</a>',
], '', $htmlPublicacao, $ajustesPublicacao);
conferir($ajustesPublicacao === 2, 'reproduzir página de publicação anterior');
file_put_contents($paginaPublicacao, $paginaPublicacaoLegada);
cdpConta('Network.enable', []);
cdpConta('Network.setBlockedURLs', ['urls'=>['*rede.js*']]);
try {
    abrirE06('publicar.php');
    aguardar(fn() => js("return document.querySelector('#estado-publicacao').textContent.includes('Falha ao carregar') &&
        !document.querySelector('#repetir-publicacao').hidden && document.querySelector('#publicacao').hidden"),
        'página de publicação anterior explica a falha de carregamento');
    cdpConta('Network.setBlockedURLs', ['urls'=>[]]);
    js("document.querySelector('#repetir-publicacao').click()");
    aguardar(fn() => js("return !document.querySelector('#publicacao').hidden &&
        document.querySelector('#nome-banca').textContent==='Feira direta'"), 'nova tentativa carrega a banca e o formulário');
} finally {
    cdpConta('Network.setBlockedURLs', ['urls'=>[]]);
    cdpConta('Network.disable', []);
    file_put_contents($paginaPublicacao, $htmlPublicacao);
}
echo "OK · Publicação Chromium · página anterior e nova tentativa após bloqueio do script de rede.\n";
abrirE06('publicar.php');
aguardar(fn()=>js("return !document.querySelector('#publicacao').hidden"),'reabertura no Chromium pelo cookie do dispositivo');
conferir(js("return document.querySelector('#nome-banca').textContent==='Feira direta' &&
    document.documentElement.scrollWidth <= innerWidth"),'banca própria e publicação responsiva');
conferir(js("return !!document.querySelector('#publicacao input[name=foto]:not([capture])')"),'galeria disponível ao lado da câmera');

passoConta(<<<'JS'
    const original=window.fetch.bind(window);
    const envios=window.enviosDeTeste=[];
    window.fetch=async(url,opcoes)=>{
        if(url!=='acesso.php?foto=1') return original(url,opcoes);
        envios.push(opcoes.body);
        if(new TextEncoder().encode(opcoes.body).length>64000){
            return new Response('<h1>Limite de envio</h1>',{status:413});
        }
        const resposta=await original(url,opcoes);
        if(envios.length===2 && resposta.ok) throw new TypeError('Resposta perdida no ensaio');
        return resposta;
    };
    const f=document.querySelector('#publicacao');
    const canvas=document.createElement('canvas');
    canvas.width=1024;
    canvas.height=768;
    const contexto=canvas.getContext('2d');
    const pixels=contexto.createImageData(canvas.width,canvas.height);
    let cor=1;
    for(let i=0;i<pixels.data.length;i+=4){
        cor^=cor<<13;
        cor^=cor>>>17;
        cor^=cor<<5;
        pixels.data.set([cor&255,(cor>>>8)&255,(cor>>>16)&255,255],i);
    }
    contexto.putImageData(pixels,0,0);
    const foto=await new Promise(resolve=>canvas.toBlob(resolve,'image/png'));
    if(foto.size<=1000000 || foto.size>4000000) throw new Error('PNG de teste fora da faixa');
    const selecao=new DataTransfer();
    selecao.items.add(new File([foto],'foto-da-camera.png',{type:foto.type}));
    f.elements.camera.files=selecao.files;
    f.elements.camera.dispatchEvent(new Event('change'));
    f.elements.nomeProduto.value='Ovos da feira direta';
    f.elements.preco.value='12,50';
    f.elements.conteudo.value='12';
    f.elements.categoria.value='nova';
    f.elements.categoria.dispatchEvent(new Event('change'));
    f.elements.novaCategoria.value='Ovos cadastrados pelo vendedor';
    f.requestSubmit();
    JS);
aguardar(fn()=>js("return window.enviosDeTeste.length===2 &&
    document.querySelector('#estado-publicacao').textContent.includes('Tente novamente com os mesmos dados')"),
    'HTTP 413 repete com foto menor e o ensaio perde a resposta da publicação');
js("document.querySelector('#publicacao').requestSubmit()");
aguardar(fn()=>js("return document.querySelector('#estado-publicacao').textContent==='Oferta publicada.'"),'publicação completa pelo navegador');
conferir(js("const [inicial,reduzido,repetido]=window.enviosDeTeste;
    return window.enviosDeTeste.length===3 && inicial.length<485000 && reduzido.length<=64000 && reduzido===repetido &&
        JSON.parse(inicial).chaveEnvio===JSON.parse(reduzido).chaveEnvio"),'compressão e reenvio preservam a chave de publicação');
conferir($pdo->query("SELECT COUNT(*) FROM agb_oferta o JOIN agb_lote l ON l.id=o.lote_id
    JOIN agb_produto p ON p.id=l.produto_id WHERE p.nome='Ovos da feira direta'")->fetchColumn()===1,
    'reenvio após resposta perdida publica uma única oferta');
js("document.querySelector('#resultado-publicacao a').click()");
aguardar(fn()=>js("return !!document.querySelector('article:target') &&
    Array.from(document.querySelectorAll('article:target a')).some(a=>a.textContent==='Comprar para retirada')"),
    'oferta publicada abre compra direta');
abrirE06('index.php?q=Ovos+da+feira+direta');
conferir(js("const grupo=document.querySelector('.grade-feira [data-par]');
    return grupo.querySelectorAll('article').length===1 && !grupo.querySelector('[data-trocar]') &&
        grupo.querySelector('.nota').textContent.includes('outra banca')"), 'a oferta avulsa explica quando há comparação');
js("document.querySelector('.grade-feira .nota a').click()");
aguardar(fn()=>js("const f=document.querySelector('#publicacao'); const referencia=document.querySelector('#referencia-publicacao');
    return !f.hidden && f.elements.nomeProduto.value==='Ovos da feira direta' && f.elements.unidade.value==='un' &&
        f.elements.variedade.value==='Padrão' && !referencia.hidden && referencia.textContent.includes(f.elements.localidade.value)"),
    'anunciar o mesmo produto conserva o nome, a unidade e a variedade');
abrirE06('index.php?q=Alface+do+ensaio+direto&ordem=preco');
conferir(js("const [a,b]=document.querySelectorAll('.dupla-feira article');
    return !!b && a.getBoundingClientRect().top===b.getBoundingClientRect().top &&
        a.getBoundingClientRect().left<b.getBoundingClientRect().left && !!b.querySelector('[data-trocar]')"),
    'as novas ofertas aparecem em duas colunas com troca no celular');
js("const [a,b]=document.querySelectorAll('.dupla-feira article');
    window.cartoesDaPublicacao=[a.dataset.oferta,b.dataset.oferta]; b.querySelector('[data-trocar]').click()");
aguardar(fn()=>js("const [a,b]=document.querySelectorAll('.dupla-feira article');
    return a.dataset.oferta===cartoesDaPublicacao[0] && b.dataset.oferta!==cartoesDaPublicacao[1] &&
        !!document.querySelector('.quadro-analise')"), 'troca das publicações novas mantém o outro cartão e a análise');
abrirE06('conta.php');
aguardar(fn()=>js("return [...document.querySelectorAll('#conteudo button')].some(b=>b.textContent==='Minha banca · Feira direta')"),
    'entrada na banca própria');
js("[...document.querySelectorAll('#conteudo button')].find(b=>b.textContent==='Minha banca · Feira direta').click()");
aguardar(fn()=>js("return [...document.querySelectorAll('#conteudo details')].some(d=>d.querySelector('summary')?.textContent.startsWith('Ovos da feira direta ·'))"),
    'produto novo aparece no painel da banca');
js("const d=[...document.querySelectorAll('#conteudo details')].find(d=>d.querySelector('summary')?.textContent.startsWith('Ovos da feira direta ·'));
    d.open=true; [...d.querySelectorAll('button')].find(b=>b.textContent==='Editar produto').click();
    const f=d.querySelector('form'); f.elements.nomeProduto.value='Ovos editados no celular'; f.requestSubmit()");
aguardar(fn()=>js("return [...document.querySelectorAll('#conteudo summary')].some(s=>s.textContent.startsWith('Ovos editados no celular ·'))"),
    'vendedor salva o nome no painel');
js("window.confirm=()=>true; const d=[...document.querySelectorAll('#conteudo details')].find(d=>d.querySelector('summary')?.textContent.startsWith('Ovos editados no celular ·'));
    [...d.querySelectorAll('button')].find(b=>b.textContent==='Excluir produto').click()");
aguardar(fn()=>js("return document.querySelector('#aviso').textContent==='Produto excluído da feira.' &&
    ![...document.querySelectorAll('#conteudo summary')].some(s=>s.textContent.startsWith('Ovos editados no celular ·'))"),
    'vendedor exclui o produto pelo painel');
echo "OK · Feira direta Chromium · câmera, retorno do login, retomada sem login, publicação e compra no celular.\n";
