<?php
declare(strict_types=1);

configEnsaio('Feira', ['dominio'=>$cfgDemoConta['dominio']] + $cfgDemoFeira);
configEnsaio('Contas',$cfgDemoConta);
$pdo->exec('USE ensaio_ficticio');
$semArmazenamento = cdpConta('Page.addScriptToEvaluateOnNewDocument', ['source'=> <<<'JS'
    for (const chave of ['sessionStorage','localStorage']) {
        Object.defineProperty(window,chave,{get(){throw new DOMException('bloqueado','SecurityError')}});
    }
    JS])['identifier'];
try {
    cdpConta('Emulation.setDeviceMetricsOverride', ['width'=>390,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
    abrirE06('index.php?q=acai');
    driver("$sessao/cookie", null, 'DELETE');
    abrirE06('index.php?q=acai');
    $idFavorito = js("const botao=document.querySelector('article [data-salvar]'); botao.click(); return botao.dataset.salvar");
    aguardar(fn() => js("return !!document.querySelector('.aviso-favorito a')"), 'entrada pela bandeirinha');
    js("document.querySelector('.aviso-favorito a').click()");
    aguardar(fn() => js("return !!document.querySelector('#conteudo input[name=email]')"), 'formulário pela bandeirinha');
    js("const f=document.querySelector('#conteudo form'); f.elements.email.value=arguments[0].email;
        f.elements.senha.value=arguments[0].senha; f.requestSubmit()", [$loginE06]);
    aguardar(fn() => js("return document.querySelector('article:target')?.dataset.oferta===arguments[0] &&
        new URL(location.href).searchParams.get('q')==='acai'", [$idFavorito]),
        'login conserva oferta e busca sem armazenamento no navegador');
    echo "OK · Login Chromium · bandeirinha retorna ao cartão com a busca preservada.\n";
    foreach ([320,768,1440] as $largura) {
        cdpConta('Emulation.setDeviceMetricsOverride', ['width'=>$largura,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>$largura < 700]);
        abrirE06('loja.php?id=' . $ritaE07 . '&oferta=' . $ofertaE07 . '#oferta-' . $ofertaE07);
        js("document.querySelector(':target a[href*=cotacao]').click()");
        aguardar(fn() => js("return !document.querySelector('#cotacao').hidden"), 'cotação independente da conversa');
        conferir(js("return document.querySelector('#termos').textContent.includes('Lote') &&
            document.documentElement.scrollWidth <= innerWidth"), "termos e largura $largura");
        js("const f=document.querySelector('#calcular');f.elements.pacotes.value=2;f.requestSubmit()");
        aguardar(fn() => js("return document.querySelector('#termos').textContent.includes('46,00')"), 'cotação refeita');
    }
    driver("$sessao/cookie", null, 'DELETE');
    $pera = e05DemoId('oferta-pera-rita');
    abrirE06('loja.php?id=' . $ritaE07 . '&oferta=' . $pera . '#oferta-' . $pera);
    js("Array.from(document.querySelectorAll(':target .acoes-loja a')).find(a=>a.href.includes('atendimento.php?oferta=')).click()");
    aguardar(fn() => js("return document.querySelector('#entrar-atendimento') && !document.querySelector('#entrar-atendimento').hidden"),
        'autenticação pedida para mensagem privada');
    js("document.querySelector('#entrar-atendimento').click()");
    aguardar(fn() => js("return !!document.querySelector('[name=email]')"), 'página de entrada');
    js("document.querySelector('[name=email]').value=arguments[0].email;document.querySelector('[name=senha]').value=arguments[0].senha;
        document.querySelector('#conteudo form').requestSubmit()", [$loginE06]);
    aguardar(fn() => js("return !!document.querySelector('#conversa') && !document.querySelector('#conversa').hidden"), 'retorno ao canal');
    conferir(js("return document.querySelector('h1').textContent.includes('Pera Williams') && !document.querySelector('#mensagens li')"),
        'canal da oferta e envio explícito');
    js("document.querySelector('#texto').value='Ainda tem para sábado? <b>Mensagem literal</b>';
        document.querySelector('#enviar').requestSubmit()");
    aguardar(fn() => js("return document.querySelector('#mensagens li')?.textContent.includes('<b>Mensagem literal</b>')"), 'mensagem buyer');
    $canalNavegador = js("return new URL(location.href).searchParams.get('id')");
    driver("$sessao/cookie", null, 'DELETE');
    abrirE06('conta.php');
    aguardar(fn() => js("return !!document.querySelector('[name=email]')"), 'entrada da banca');
    passoConta("await salvar('entrar', arguments[0], '')", [$loginRita]);
    passoConta("await salvar('perfil', {espaco:'vendedor',banca:arguments[0]}, '')", [$ritaE07]);
    js("Array.from(document.links).find(a=>a.textContent==='Conversas da banca').click()");
    aguardar(fn() => js("return !!document.querySelector('#lista-conversas a')"), 'listagem de atendimentos');
    js("Array.from(document.links).find(a=>a.href.includes(arguments[0])).click()", [$canalNavegador]);
    aguardar(fn() => js("return document.querySelector('#mensagens li')?.textContent.includes('Mensagem literal')"), 'atendente lê a mensagem');
    js("document.querySelector('#texto').value='Sim, na janela da oferta.'; document.querySelector('#enviar').requestSubmit()");
    aguardar(fn() => js("return document.querySelector('#mensagens li[data-lado=banca]')?.textContent.includes('Sim, na janela')"),
        'atendente responde pelo próprio painel');
    cdpConta('Emulation.setDeviceMetricsOverride', ['width'=>320,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
    conferir(js("document.documentElement.style.fontSize='200%';return document.documentElement.scrollWidth <= innerWidth"),
        'conversa em 320 px com fonte ampliada');
    echo "OK · E07.1 Chromium · cotação responsiva, anúncio, retorno de login, conversa do comprador e resposta da banca.\n";
} finally {
    cdpConta('Page.removeScriptToEvaluateOnNewDocument',['identifier'=>$semArmazenamento]);
    configEnsaio('Feira',$leitura);
    configEnsaio('Contas',$cfgConta);
    $pdo->exec('USE ensaio');
}
