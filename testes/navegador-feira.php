<?php
declare(strict_types=1);

foreach ([320, 360, 390, 430, 768, 1024, 1366] as $largura) {
    driver("$sessao/goog/cdp/execute", ['cmd' => 'Emulation.setDeviceMetricsOverride',
        'params' => ['width' => $largura, 'height' => 840, 'deviceScaleFactor' => 1, 'mobile' => $largura < 700]]);
    driver("$sessao/url", ['url' => "$origem/feira/index.php"]);
    conferir(js("return document.querySelectorAll('article').length === 2"), 'dupla da feira');
    js("document.querySelectorAll('details[data-verifica] summary').forEach(s => s.click())");
    conferir(js("return document.querySelectorAll('details[data-verifica][open]').length === 3 &&
        document.documentElement.scrollWidth <= innerWidth"), "comparador $largura");
    conferir(js("document.querySelector('.filtros').open=true; return document.documentElement.scrollWidth <= innerWidth"),
        "filtros em $largura px");
    js("document.querySelector('.abas [value=preco]').click()");
    aguardar(fn() => js("return document.querySelector('.abas [value=preco]')?.getAttribute('aria-pressed')==='true'"), 'ordenação');
    js("document.querySelector('[type=search]').value='acai'; document.querySelector('button').click()");
    aguardar(fn() => js("return location.search.includes('q=acai') && document.querySelectorAll('article').length === 2
        && location.search.includes('ordem=preco')"), 'filtro mantém a ordem');
}
echo "OK · Feira Chromium em sete larguras, detalhes, comparação, busca sem acento e ordenação.\n";
