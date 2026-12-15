<?php
declare(strict_types=1);

driver("$sessao/url", ['url' => "$origemConta/feira/conta.php"]);
aguardar(fn() => js("return document.querySelector('input[name=email]') !== null"), 'login do catálogo');
passoConta("await salvar('entrar', arguments[0], '')", [$outraConta]);
passoConta("await salvar('perfil', {espaco:'vendedor', banca:arguments[0]}, '')", [$bancaE04]);
conferir(js("return document.querySelectorAll('input[type=file]').length === 2 &&
    document.querySelector('input[capture=environment]') && !!document.querySelector('input[type=file]:not([capture])')"),
    'câmera e alternativa por galeria');
foreach (['input[capture=environment]', 'input[type=file]:not([capture])'] as $seletor) {
    $el = driver("$sessao/element", ['using' => 'css selector', 'value' => $seletor]);
    $identificador = array_values($el)[0];
    driver("$sessao/element/$identificador/value", ['text' => realpath(__DIR__ . '/recursos/ovos.webp')]);
    aguardar(fn() => js("const f=document.querySelector(arguments[0]);return f.files.length===1 &&
        f.closest('form').querySelector('img').complete", [$seletor]), 'prévia no navegador');
    js("document.querySelector(arguments[0]).closest('form').requestSubmit()", [$seletor]);
    aguardar(fn() => js("return !ocupado && document.querySelector('#aviso').textContent.startsWith('Foto enviada')"), 'foto pela interface');
}
foreach ([320, 390, 1366] as $largura) {
    cdpConta('Emulation.setDeviceMetricsOverride', ['width' => $largura, 'height' => 900,
        'deviceScaleFactor' => 1, 'mobile' => $largura < 700]);
    conferir(js("for (const d of document.querySelectorAll('details')) d.open=true;
        return document.documentElement.scrollWidth <= innerWidth"), "Minha banca em $largura px");
}
passoConta("await salvar('sair', {}, '')");
driver("$sessao/url", ['url' => "$origem/feira/loja.php?id=" . $pdo->query('SELECT HEX(@b1)')->fetchColumn()]);
aguardar(fn() => js("return document.querySelector('.loja-oferta img')?.naturalWidth>0 &&
    !!document.querySelector('.loja-titulo h1')"), 'loja pública com foto');
echo "OK · E04 Chromium · galeria, campo de câmera simulado, prévia, loja e três larguras.\n";
