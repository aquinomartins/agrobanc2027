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
abrirE06('publicar.php');
aguardar(fn()=>js("return !document.querySelector('#publicacao').hidden"),'reabertura no Chromium pelo cookie do dispositivo');
conferir(js("return document.querySelector('#nome-banca').textContent==='Feira direta' &&
    document.documentElement.scrollWidth <= innerWidth"),'banca própria e publicação responsiva');
conferir(js("return !!document.querySelector('#publicacao input[name=foto]:not([capture])')"),'galeria disponível ao lado da câmera');

$fotoDireta = driver("$sessao/element",['using'=>'css selector','value'=>'#publicacao input[name=camera][capture]']);
$seletorDireta = array_values($fotoDireta)[0];
driver("$sessao/element/$seletorDireta/value",['text'=>realpath(__DIR__ . '/recursos/ovos.webp')]);
js("const original=window.fetch.bind(window);
    window.fetch=async(url,opcoes)=>{
        if(url==='acesso.php?foto=1'){
            if(!window.envioRecusado){
                window.envioRecusado=opcoes.body;
                return new Response('<h1>Limite de envio</h1>',{status:413});
            }
            window.repetiuEnvio=window.envioRecusado===opcoes.body;
        }
        return original(url,opcoes);
    };
    const f=document.querySelector('#publicacao');f.elements.nomeProduto.value='Ovos da feira direta';
    f.elements.preco.value='12,50';f.elements.conteudo.value='12';f.requestSubmit()");
aguardar(fn()=>js("return document.querySelector('#estado-publicacao').textContent.includes('tamanho do envio')"),
    'recusa HTML da hospedagem informa o limite da foto');
js("document.querySelector('#publicacao').requestSubmit()");
aguardar(fn()=>js("return document.querySelector('#estado-publicacao').textContent==='Oferta publicada.'"),'publicação completa pelo navegador');
conferir(js('return window.repetiuEnvio'),'reenvio preserva os dados e a chave da publicação');
js("document.querySelector('#resultado-publicacao a').click()");
aguardar(fn()=>js("return !!document.querySelector('article:target') &&
    Array.from(document.querySelectorAll('article:target a')).some(a=>a.textContent==='Comprar para retirada')"),
    'oferta publicada abre compra direta');
echo "OK · Feira direta Chromium · câmera, retorno do login, retomada sem login, publicação e compra no celular.\n";
