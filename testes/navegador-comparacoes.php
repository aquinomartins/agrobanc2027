<?php
declare(strict_types=1);

driver("$sessao/goog/cdp/execute", ['cmd' => 'Emulation.setDeviceMetricsOverride',
    'params' => ['width' => 390, 'height' => 860, 'deviceScaleFactor' => 1, 'mobile' => true]]);
driver("$sessao/url", ['url' => "$origem/feira/index.php?q=acai&ordem=preco"]);
conferir(js("return document.querySelector('[name=regiao]') instanceof HTMLSelectElement &&
    document.querySelector('[name=quantidade]') instanceof HTMLInputElement"), 'filtros no navegador');
$idNavegado = js("const x=document.querySelector('[data-par]'); x.querySelector('article').scrollIntoView({block:'center'});
    return x.dataset.par;");
conferir(is_string($idNavegado), 'identificador visível');
$visiveis = $pdo->prepare("SELECT COUNT(*) FROM agb_exposicao WHERE comparacao=UNHEX(?) AND evento='visivel'");
aguardar(function () use ($visiveis, $idNavegado): bool {
    $visiveis->execute([$idNavegado]);
    return $visiveis->fetchColumn() >= 1;
}, 'exposição com cartão no viewport');
js("document.querySelector('article [data-ver-oferta]').click()");
$aberturas = $pdo->prepare("SELECT COUNT(*) FROM agb_exposicao WHERE comparacao=UNHEX(?) AND evento='abrir'");
aguardar(function () use ($aberturas, $idNavegado): bool {
    $aberturas->execute([$idNavegado]);
    return $aberturas->fetchColumn() === 1;
}, 'abrir após conferência');
aguardar(fn() => js("return !!document.querySelector('.loja-oferta:target')"), 'loja da oferta escolhida');
driver("$sessao/url", ['url' => "$origem/feira/index.php?q=acai&ordem=preco"]);
$pdo->exec('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=@o');
try {
    js("document.querySelector('article [data-ver-oferta]').click()");
    aguardar(fn() => js("return location.pathname.endsWith('/loja.php') &&
        [...document.querySelectorAll('p[role=status]')].some(a=>a.textContent.includes('mudaram'))"), 'comparação vencida detectada no destino');
    conferir(js("const cotacao=document.querySelector('a[href*=cotacao]');
        return !!cotacao && !new URL(cotacao.href).searchParams.has('par')"), 'compra usa as condições vigentes');
} finally {
    $pdo->exec('UPDATE agb_publicacao SET liberada=1 WHERE oferta_id=@o');
}
echo "OK · E05 Chromium · exposição visível, abertura e aviso de comparação desatualizada.\n";
