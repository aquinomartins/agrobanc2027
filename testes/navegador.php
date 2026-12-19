<?php
declare(strict_types=1);

// WebDriver local via HTTP e JavaScript nativo. Perfil e CA exclusivos do ensaio.
function driver(string $rota, array|object|null $corpo = null, string $metodo = 'POST'): mixed
{
    global $portaDriver;
    $payload = $corpo === null ? '' : json_encode($corpo, JSON_THROW_ON_ERROR);
    $http = curl_init("http://127.0.0.1:$portaDriver/$rota");
    curl_setopt_array($http, [
        CURLOPT_CUSTOMREQUEST => $metodo, CURLOPT_TIMEOUT => 30, CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_POSTFIELDS => $payload,
    ]);
    $texto = curl_exec($http);
    conferir(is_string($texto), 'resposta do WebDriver');
    $r = json_decode($texto, true, 32, JSON_THROW_ON_ERROR)['value'];
    if (isset($r['error'])) {
        throw new RuntimeException('WebDriver: ' . $r['error']);
    }
    return $r;
}

function js(string $script, array $args = []): mixed
{
    global $sessao;
    return driver("$sessao/execute/sync", ['script' => $script, 'args' => $args]);
}

putenv("HOME=$lab");
putenv("XDG_CONFIG_HOME=$lab/.config");
putenv("XDG_DATA_HOME=$lab/.local/share");
foreach (["$lab/.pki/nssdb", "$lab/.local/share/pki/nssdb"] as $db) {
    mkdir($db, 0700, true);
    processo(['certutil', '-N', '-d', "sql:$db", '--empty-password']);
    processo(['certutil', '-A', '-d', "sql:$db", '-t', 'C,,', '-n', 'Agrobanc Lab', '-i', 'ca.crt']);
}
$portaDriver = porta();
processo(['chromedriver', "--port=$portaDriver"], true);
aguardar(fn() => (bool)@fsockopen('127.0.0.1', $portaDriver), 'WebDriver');
$resposta = driver('session', ['capabilities' => ['alwaysMatch' => [
    'browserName' => 'chrome',
    'goog:chromeOptions' => [
        'binary' => trim(shell_exec('command -v chromium')),
        'args' => ['--headless', '--disable-gpu', '--remote-debugging-pipe', '--disable-dev-shm-usage', '--disable-background-networking',
            '--no-first-run', '--no-default-browser-check', "--user-data-dir=$lab/chrome"],
    ],
]]]);
$sessao = 'session/' . $resposta['sessionId'];
echo 'Chromium ' . $resposta['capabilities']['browserVersion'] . "\n";
try {
    conferir(!$fixo || $resposta['capabilities']['browserVersion'] === $versoes['chromium'], 'Chromium fixado');
    if (in_array('--gerador', $argv, true)) {
        driver("$sessao/url", ['url' => 'file://' . realpath('entrega/INICIO.html')]);
        conferir(js("return !!document.querySelector('#gerar')"), 'acesso local ao INICIO.html');
        conferir(js("document.querySelector('#gerar').click(); return /^[a-f0-9]{48}$/.test(document.querySelector('#chave').value)"), 'gerador local');
        echo "OK · geração local de chave pelo INICIO.html.\n";
    } else {
        echo "PENDENTE · gerador file:// no PC do titular.\n";
    }
    foreach ([320, 390, 1366] as $largura) {
        driver("$sessao/goog/cdp/execute", ['cmd' => 'Emulation.setDeviceMetricsOverride',
            'params' => ['width' => $largura, 'height' => 840, 'deviceScaleFactor' => 1, 'mobile' => $largura < 700]]);
        driver("$sessao/url", ['url' => "$origem/index.php"]);
        conferir(js("return isSecureContext && !!document.querySelector('#chave') && innerWidth === $largura"), 'página segura');
        conferir(js("return document.documentElement.scrollWidth <= innerWidth"), 'largura do formulário');
        js("document.querySelector('#chave').value = arguments[0]; document.querySelector('#entrar').click()", [$config['chave']]);
        foreach (['' => 'FEIRA-01', '02_trocar' => 'FEIRA-02', '03_restaurar' => 'FEIRA-01'] as $sql => $valor) {
            if ($sql) {
                importar($sql);
                js("document.querySelector('#repetir').click()");
            }
            aguardar(fn() => js("return !document.querySelector('#resultados').hidden &&
                document.querySelector('#marcador').textContent === arguments[0]", [$valor]), "DOM $valor");
            conferir(js("return document.querySelectorAll('.linha:not(.falhou)').length === 8 &&
                document.querySelector('#chave').value === '' && document.documentElement.scrollWidth <= innerWidth &&
                getComputedStyle(document.querySelector('#repetir')).cursor === 'pointer'"), 'indicadores e largura');
        }
        conferir(js("document.documentElement.style.fontSize = '200%'; document.body.style.fontSize = '2rem';
            return document.documentElement.scrollWidth <= innerWidth"), 'texto ampliado');
        js("document.querySelector('#sair').click()");
        aguardar(fn() => js("return document.querySelector('#aviso').textContent === 'Sessão encerrada.'"), 'encerrar');
        conferir(driver("$sessao/cookie", null, 'GET') === [], 'cookie eliminado');
        echo "OK · $largura px · 8/8 · FEIRA-01 → FEIRA-02 → FEIRA-01, sem rolagem horizontal e sessão encerrada.\n";
    }
    require __DIR__ . '/navegador-feira.php';
    require __DIR__ . '/navegador-comparacoes.php';
    require __DIR__ . '/navegador-contas.php';
    cdpConta('Page.addScriptToEvaluateOnNewDocument',['source'=>
        'AbortSignal.timeout=undefined; crypto.randomUUID=undefined; window.createImageBitmap=undefined;']);
    require __DIR__ . '/navegador-catalogo.php';
    require __DIR__ . '/navegador-troca.php';
    require __DIR__ . '/navegador-atendimento.php';
    require __DIR__ . '/navegador-pedidos.php';
    // A feira direta publica dois produtos adicionais em um ensaio independente.
    $pdo->exec('DELETE FROM agb_limite');
    require __DIR__ . '/feira-direta.php';
    configEnsaio('Feira', ['dominio'=>$cfgConta['dominio']] + $leitura);
    try {
        require __DIR__ . '/navegador-feira-direta.php';
    } finally {
        configEnsaio('Feira', $leitura);
    }
    require __DIR__ . '/navegador-apresentacao.php';
} finally {
    driver($sessao, null, 'DELETE');
}
