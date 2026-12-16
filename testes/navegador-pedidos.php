<?php
declare(strict_types=1);

configEnsaio('Feira', ['dominio'=>$cfgDemoConta['dominio']] + $cfgDemoFeira);
configEnsaio('Contas',$cfgDemoConta);
$pdo->exec('USE ensaio_ficticio');
try {
    driver("$sessao/cookie",null,'DELETE');
    cdpConta('Emulation.setDeviceMetricsOverride',['width'=>360,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
    abrirE06('conta.php');
    aguardar(fn()=>js("return !!document.querySelector('[name=email]')"),'login para comprar');
    passoConta("await salvar('entrar', arguments[0], '')",[$loginE06]);
    abrirE06('loja.php?id=' . $ritaE07 . '&oferta=' . $peraE072 . '#oferta-' . $peraE072);
    js("document.querySelector(':target a[href*=cotacao]').click()");
    aguardar(fn()=>js("return !document.querySelector('#revisar-pedido').hidden"),'compra direta disponível');
    js("document.querySelector('#revisar-pedido').click()");
    aguardar(fn()=>js("return document.querySelector('#titulo-pedido')?.textContent==='Revise seu pedido'"),'revisão antes do aceite');
    conferir(js("return document.querySelector('#termos').textContent.includes('23,00') &&
        document.querySelector('#termos').textContent.includes('Local de retirada') &&
        document.documentElement.scrollWidth<=innerWidth"), 'termos com preço e retirada em 360 px');
    $antes = $pdo->query('SELECT COUNT(*) FROM agb_pedido')->fetchColumn();
    js("const original=window.fetch.bind(window);
        window.fetch=async(...args)=>{const r=await original(...args);
            if(args[1]?.body?.includes('pedidoConfirmar')) throw Error('resposta perdida no ensaio');
            return r};
        const b=document.querySelector('#confirmar-pedido button');b.click();b.click()");
    aguardar(fn()=>js("return document.querySelector('#titulo-pedido')?.textContent==='Pedido confirmado'"),'recuperação consultando a intenção');
    conferir($pdo->query('SELECT COUNT(*) FROM agb_pedido')->fetchColumn() === $antes+1, 'duplo toque criou um único pedido');
    $intencaoNavegador = js("return new URL(location.href).searchParams.get('intencao')");
    js("Array.from(document.links).find(a=>a.textContent==='Meus pedidos').click()");
    aguardar(fn()=>js("return !!document.querySelector('#lista-conversas a[href*=\"'+arguments[0]+'\"]')",[$intencaoNavegador]),'pedido no histórico do comprador');
    driver("$sessao/cookie",null,'DELETE');
    abrirE06('conta.php');
    aguardar(fn()=>js("return !!document.querySelector('[name=email]')"),'login para consultar como banca');
    passoConta("await salvar('entrar', arguments[0], '')",[$loginRita]);
    passoConta("await salvar('perfil', {espaco:'vendedor',banca:arguments[0]}, '')",[$ritaE07]);
    js("Array.from(document.links).find(a=>a.textContent==='Agenda, avisos e resultados').click()");
    aguardar(fn()=>js("return Array.from(document.querySelectorAll('.painel-avisos h2')).some(e=>e.textContent==='Agenda da banca')"),
        'agenda da banca no navegador');
    aguardar(fn()=>js("return !!document.querySelector('.painel-avisos form')"),'formulário de resultados da própria banca');
    js("document.querySelector('.painel-avisos form').requestSubmit()");
    aguardar(fn()=>js("return Array.from(document.querySelectorAll('.painel-avisos dt')).some(e=>e.textContent==='Pedidos')"),
        'resultados da banca no navegador');
    abrirE06('conta.php');
    aguardar(fn()=>js("return Array.from(document.links).some(a=>a.textContent==='Pedidos da banca')"),'volta à banca');
    js("Array.from(document.links).find(a=>a.textContent==='Pedidos da banca').click()");
    aguardar(fn()=>js("return !!document.querySelector('#lista-conversas a[href*=\"'+arguments[0]+'\"]')",[$intencaoNavegador]),'pedido na caixa da banca');
    js("document.querySelector('#lista-conversas a[href*=\"'+arguments[0]+'\"]').click()",[$intencaoNavegador]);
    aguardar(fn()=>js("return document.querySelector('#titulo-pedido')?.textContent==='Pedido confirmado'"),'pedido encontrado pela banca');
    conferir(js("return document.querySelector('#confirmar-pedido').hidden && document.documentElement.scrollWidth<=innerWidth"),
        'banca consulta os termos aceitos');
    require __DIR__ . '/navegador-retiradas.php';
    echo "OK · E08.2 Chromium · agenda e resultados autorizados da própria banca.\n";
    echo "OK · E07.2 Chromium · revisão, duplo toque, resposta perdida, histórico do comprador e caixa da banca.\n";
} finally {
    configEnsaio('Feira',$leitura);
    configEnsaio('Contas',$cfgConta);
    $pdo->exec('USE ensaio');
}
