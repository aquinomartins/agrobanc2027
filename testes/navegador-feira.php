<?php
declare(strict_types=1);

function clicarFeira(string $seletor): void
{
    global $sessao;
    $elemento = driver("$sessao/element", ['using'=>'css selector', 'value'=>$seletor]);
    $id = $elemento['element-6066-11e4-a52e-4f735466cecf'];
    try {
        driver("$sessao/element/$id/click", (object)[]);
    } catch (RuntimeException $erro) {
        throw new RuntimeException("Clique em $seletor: " . $erro->getMessage(), 0, $erro);
    }
}

function tocarOferta(string $seletor): string
{
    global $sessao;
    js("document.querySelector(arguments[0]).scrollIntoView({block:'center',inline:'nearest'})", [$seletor]);
    $alvo = js("const link=document.querySelector(arguments[0]), r=link.getBoundingClientRect();
        const x=Math.round(r.left+r.width/2), y=Math.round(r.top+r.height/2);
        return {x,y, livre:link.contains(document.elementFromPoint(x,y)), altura:r.height,
            oferta:link.closest('article').dataset.oferta};", [$seletor]);
    conferir($alvo['livre'] && $alvo['altura'] >= 44, 'alvo do toque visível e desobstruído');
    $ponto = ['x'=>$alvo['x'], 'y'=>$alvo['y']];
    foreach (['touchStart'=>[$ponto], 'touchEnd'=>[]] as $tipo => $pontos) {
        driver("$sessao/goog/cdp/execute", ['cmd'=>'Input.dispatchTouchEvent',
            'params'=>['type'=>$tipo,'touchPoints'=>$pontos]]);
    }
    return $alvo['oferta'];
}

foreach ([320,360,390,637,768,1024,1440] as $largura) {
    driver("$sessao/goog/cdp/execute", ['cmd' => 'Emulation.setDeviceMetricsOverride',
        'params' => ['width' => $largura, 'height' => 840, 'deviceScaleFactor' => 1, 'mobile' => $largura < 700]]);
    driver("$sessao/url", ['url' => "$origem/feira/index.php"]);
    conferir(js("return document.querySelectorAll('article').length === 2 &&
        document.querySelectorAll('article [data-ver-oferta]').length === 2 && document.querySelector('.analise-link') instanceof HTMLAnchorElement"),
        'dupla e acesso ao comparador');
    conferir(js("document.querySelector('.filtros').open=true; return document.documentElement.scrollWidth <= innerWidth"),
        "filtros em $largura px");
    js("document.querySelector('.abas [value=preco]').click()");
    aguardar(fn() => js("return document.querySelector('.abas [value=preco]')?.getAttribute('aria-pressed')==='true'"), 'ordenação');
    js("document.querySelector('[type=search]').value='acai'; document.querySelector('.buscar-feira').click()");
    aguardar(fn() => js("return location.search.includes('q=acai') && document.querySelectorAll('article').length === 2
        && location.search.includes('ordem=preco')"), 'filtro mantém a ordem');
}
echo "OK · Feira Chromium em sete larguras, busca sem acento e ordenação.\n";

driver("$sessao/goog/cdp/execute", ['cmd' => 'Emulation.setDeviceMetricsOverride',
    'params' => ['width' => 390, 'height' => 844, 'deviceScaleFactor' => 1, 'mobile' => true]]);
driver("$sessao/url", ['url' => "$origem/feira/index.php"]);
foreach (['quantidade', 'dia', 'precoMax'] as $campo) {
    js("document.querySelector('[data-filtro='+arguments[0]+']').scrollIntoView({block:'center'})", [$campo]);
    clicarFeira("[data-filtro=$campo]");
    conferir(js("const ativo=document.activeElement;
        return document.querySelector('details.filtros').open && ativo.name===arguments[0] &&
            ativo.getBoundingClientRect().top>=document.querySelector('.topo-feira').getBoundingClientRect().bottom",
        [$campo]), "atalho abre e mostra $campo");
}
conferir(js("const f=document.querySelector('form.busca'), aplicar=f.querySelector('.filtros-acoes button');
    f.elements.quantidade.value='200'; aplicar.click();
    return !f.elements.unidade.validity.valid && !new URL(location.href).searchParams.has('quantidade')"),
    'peso orienta a escolher a unidade');
conferir(js("const f=document.querySelector('form.busca'), aplicar=f.querySelector('.filtros-acoes button');
    f.elements.unidade.value='g'; f.elements.precoMax.value='0'; aplicar.click();
    return !f.elements.precoMax.validity.valid && !new URL(location.href).searchParams.has('precoMax')"),
    'preço zero recebe mensagem no campo');
js("const f=document.querySelector('form.busca'); f.elements.precoMax.value='30,50';
    f.elements.precoMax.dispatchEvent(new Event('input',{bubbles:true}));
    f.querySelector('.filtros-acoes button').click()");
aguardar(fn() => js("const p=new URL(location.href).searchParams;
    return p.get('quantidade')==='200' && p.get('unidade')==='g' && p.get('precoMax')==='30,50' &&
        document.activeElement!==document.querySelector('.busca-fixa input') && document.querySelector('.filtros').open"),
    'Aplicar filtros usa os campos sem reabrir o teclado de busca');
js("document.querySelector('.filtros-acoes a').click()");
aguardar(fn() => js("return !location.search && document.querySelectorAll('article').length===2"), 'limpar filtros');
configEnsaio('Contas', ['dominio'=>$host] + $cfgConta);
try {
    driver("$sessao/url", ['url' => "$origem/feira/index.php"]);
    js("document.querySelector('.filtros summary').click();
        const metrica=document.querySelector('[data-estatistica]'); metrica.value='total';
        metrica.dispatchEvent(new Event('change',{bubbles:true}))");
    aguardar(fn() => js("return !document.querySelector('[data-metrica=total]').hidden && document.querySelector('[data-metrica=unitario]').hidden"), 'preferência da análise');
    clicarFeira('.menu summary');
    clicarFeira('[data-painel]');
    aguardar(fn() => js("return !document.querySelector('.menu').open && document.querySelector('#favoritos').open &&
        document.querySelector('#favoritos').getBoundingClientRect().top>=document.querySelector('.topo-feira').getBoundingClientRect().bottom &&
        !!document.querySelector('[data-colecao] a[href*=conta]')"), 'favoritos visíveis para visitante');
    js("document.querySelector('#favoritos summary').click();
        const botao=document.querySelector('article [data-salvar]');
        botao.scrollIntoView({block:'center'}); window.posicaoFavorito=scrollY;
        window.ofertaFavorito=botao.dataset.salvar");
    clicarFeira('article [data-salvar]');
    aguardar(fn() => js("const a=document.querySelector('.aviso-favorito a');
        return a===document.activeElement && !!a && Math.abs(scrollY-posicaoFavorito)<2 &&
            new URL(a.href).searchParams.get('retorno').endsWith('#oferta-'+ofertaFavorito)"),
        'entrada para salvar mantém a rolagem e retorna à oferta');
    conferir(js("const menu=document.querySelector('.menu'); menu.querySelector('summary').click();
        document.dispatchEvent(new KeyboardEvent('keydown',{key:'Escape',bubbles:true}));
        return !menu.open && document.activeElement===menu.querySelector('summary')"), 'menu fecha com Escape');
    clicarFeira('.menu summary');
    clicarFeira('.menu a[href="conta.php"]');
    aguardar(fn() => js("return location.pathname.endsWith('/conta.php')"), 'Minha conta abre pelo menu');
} finally {
    configEnsaio('Contas', $cfgConta);
}
driver("$sessao/goog/cdp/execute", ['cmd'=>'Emulation.setTouchEmulationEnabled', 'params'=>['enabled'=>true]]);
try {
    foreach ([320,390] as $largura) {
        driver("$sessao/goog/cdp/execute", ['cmd'=>'Emulation.setDeviceMetricsOverride',
            'params'=>['width'=>$largura,'height'=>844,'deviceScaleFactor'=>1,'mobile'=>true]]);
        foreach ([1,2] as $lado) {
            driver("$sessao/url", ['url' => "$origem/feira/index.php"]);
            js("const normal=window.fetch; window.fetch=(url,opts)=>typeof url==='string' && url.startsWith('feira.php?id=')
                ? new Promise(()=>{}) : normal(url,opts);
                document.addEventListener('click',e=>{
                    const antigo=e.target.closest('[data-abrir]');
                    if (!antigo) return;
                    e.preventDefault();
                    fetch('feira.php?id='+antigo.closest('[data-par]').dataset.par);
                })");
            $ofertaTocada = tocarOferta("article[data-posicao=\"$lado\"] [data-ver-oferta]");
            aguardar(fn() => js("return location.pathname.endsWith('/loja.php') &&
                document.querySelector('.loja-oferta:target')?.id==='oferta-'+arguments[0] &&
                new URL(location.href).searchParams.has('par')", [$ofertaTocada]), "toque abre a oferta $lado a $largura px");
        }
    }
} finally {
    driver("$sessao/goog/cdp/execute", ['cmd'=>'Emulation.setTouchEmulationEnabled', 'params'=>['enabled'=>false]]);
}
foreach (['loja', 'conta', 'atendimento', 'publicar', 'pedido', 'suporte', 'avisos', 'mecanismos'] as $pagina) {
    if ($pagina !== 'loja') driver("$sessao/url", ['url' => "$origem/feira/$pagina.php"]);
    conferir(js("window.scrollTo(0,document.documentElement.scrollHeight);
        return document.querySelector('.topo-feira').getBoundingClientRect().top===0 &&
            document.querySelector('.barra-paginas').getBoundingClientRect().bottom===innerHeight &&
            document.documentElement.scrollWidth<=innerWidth"), "cabeçalho e rodapé de $pagina no celular");
}
echo "OK · Controles da feira no Chromium · filtros rápidos e aplicação, métrica, favoritos, menu e oferta.\n";
