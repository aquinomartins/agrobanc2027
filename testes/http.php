<?php
declare(strict_types=1);

$cookie = $csrf = '';
function requisitar(int $status, string $codigo, array|string $dados, array $opcoes = []): array
{
    global $origem, $lab, $cookie, $csrf, $config;
    $metodo = $opcoes['metodo'] ?? 'POST';
    $headers = [
        'Origin: ' . ($opcoes['origem'] ?? $origem),
        'Content-Type: ' . ($opcoes['tipo'] ?? 'application/json'),
        'X-Agrobanc: E01', 'X-CSRF-Token: ' . ($opcoes['csrf'] ?? $csrf),
    ];
    if ($cookie !== '') {
        $headers[] = "Cookie: $cookie";
    }
    $contexto = stream_context_create([
        'ssl' => ['cafile' => "$lab/ca.crt"],
        'http' => [
            'method' => $metodo, 'timeout' => 10, 'header' => $headers, 'ignore_errors' => true,
            'follow_location' => 0, 'content' => is_array($dados) ? json_encode($dados) : $dados,
        ],
    ]);
    $url = $opcoes['url'] ?? $origem;
    $corpo = file_get_contents("$url/verificar.php", false, $contexto);
    $h = implode("\n", function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header);
    conferir(str_contains($h, " $status "), "$codigo esperava $status, recebeu " . strtok($h, "\n"));
    conferir(stripos($h, 'content-type: application/json') !== false && str_contains($h, 'no-store'), 'cabeçalhos');
    $json = json_decode($corpo, true, 16, JSON_THROW_ON_ERROR);
    conferir($json['codigo'] === $codigo && preg_match('/^[0-9a-f]{24}$/D', $json['requisicaoId'])
        && str_contains($h, $json['requisicaoId']), "contrato $codigo");
    conferir(!str_contains($corpo, $config['chave']) && !str_contains($corpo, $config['senha'])
        && !str_contains($corpo, $lab), 'sem dados privados na resposta');
    if (preg_match('/^Set-Cookie: (__Host-AgrobancE01=[^;]+)(.*)$/im', $h, $m)) {
        $atributos = strtolower($m[2]);
        foreach (['secure', 'httponly', 'samesite=strict', 'path=/'] as $attr) {
            conferir(str_contains($atributos, $attr), "cookie $attr");
        }
        conferir(!str_contains($atributos, 'domain='), 'cookie restrito');
        $cookie = $m[1];
    }
    if (isset($json['csrf'])) {
        $csrf = $json['csrf'];
    }
    return $json;
}

$arquivo = "$lab/privado/config.php";
$preparar = ['acao' => 'preparar'];
$entrar = ['acao' => 'entrar', 'chave' => $config['chave']];
$testar = ['acao' => 'testar'];
$sair = ['acao' => 'sair'];
requisitar(403, 'https', $preparar, ['url' => "http://127.0.0.1:$portaHttp"]);
requisitar(405, 'metodo', '', ['metodo' => 'GET']);
requisitar(503, 'configuracao', $preparar);
file_put_contents($arquivo, '<?php return [');
requisitar(503, 'indisponivel', $preparar);
gravarConfig(['ambiente' => 'producao'] + $config);
requisitar(503, 'configuracao', $preparar);
gravarConfig($config);
touch($arquivo, time() - 172801);
requisitar(403, 'janela', $preparar);
gravarConfig($config);
requisitar(403, 'origem', $preparar, ['origem' => 'https://outro.invalid']);
requisitar(400, 'contrato', $preparar, ['tipo' => 'application/jsonx']);
requisitar(400, 'contrato', str_repeat('x', 1025));
requisitar(400, 'contrato', '{');
requisitar(400, 'contrato', $testar + ['recurso' => 'outro']);
requisitar(422, 'formato', ['acao' => 'entrar', 'chave' => []]);
requisitar(401, 'sessao', $testar);
requisitar(200, 'ok', $preparar);
conferir(strlen($csrf) === 64 && $cookie !== '', 'preparação');
requisitar(403, 'csrf', $entrar, ['csrf' => '']);
for ($i = 0; $i < 5; $i++) {
    requisitar(403, 'chave', ['acao' => 'entrar', 'chave' => bin2hex(random_bytes(24))]);
}
requisitar(429, 'tentativas', $entrar);
$cookie = $csrf = '';
requisitar(200, 'ok', $preparar);
$anterior = [$cookie, $csrf];
conferir(requisitar(200, 'ok', $entrar)['iniciada'] === true, 'entrada');
conferir($cookie !== $anterior[0] && $csrf !== $anterior[1], 'rotação');
requisitar(403, 'csrf', $testar, ['csrf' => $anterior[1]]);
requisitar(403, 'csrf', $sair, ['csrf' => '']);
foreach (['' => 'FEIRA-01', '02_trocar' => 'FEIRA-02', '03_restaurar' => 'FEIRA-01'] as $sql => $valor) {
    if ($sql) {
        importar($sql);
    }
    $r = requisitar(200, 'ok', $testar);
    conferir($r['ok'] && $r['marcador'] === $valor && $r['versao'] === 'E01.1' && is_array($r['extras']), 'marcador');
    conferir(array_column($r['itens'], 'nome') === ['HTTPS e sessão', 'PHP', 'PDO MySQL', 'Conexão', 'Banco',
        'Tabela de teste', 'Leitura do marcador', 'Gravação e reversão'], 'indicadores');
    $numero = explode('-', $versao)[0];
    conferir(str_contains($r['itens'][4]['texto'], "MySQL $numero"), 'versão do banco no diagnóstico');
    if ($numero === '8.0.37') {
        conferir(str_contains($r['itens'][4]['texto'], 'suporte'), 'ressalva sobre suporte do provedor');
    }
    foreach ($r['itens'] as $item) {
        conferir($item['ok'] === true && is_string($item['texto']), 'formato por item');
    }
    echo "HTTPS · $valor · 8/8 · " . $r['itens'][1]['texto'] . ' Extras ausentes: ' . implode(', ', $r['extras']) . "\n";
}
gravarConfig(['servidor' => '127.0.0.1', 'porta' => porta()] + $config);
$r = requisitar(503, 'diagnostico', $testar);
conferir(!$r['ok'] && $r['marcador'] === null && end($r['itens'])['nome'] === 'Conexão'
    && str_contains(file_get_contents("$lab/api.log"), $r['requisicaoId']), 'correlação de falha PDO');
gravarConfig($config);
$pdo->exec('RENAME TABLE agb_e01_verificacao TO temporaria');
conferir(!requisitar(503, 'diagnostico', $testar)['ok'], 'tabela ausente');
$pdo->exec('RENAME TABLE temporaria TO agb_e01_verificacao');
$antigos = [$cookie, $csrf];
conferir(requisitar(200, 'ok', $sair)['saiu'] && str_ends_with($cookie, '=deleted'), 'fim do cookie');
[$cookie, $csrf] = $antigos;
requisitar(401, 'sessao', $testar);
requisitar(200, 'ok', $preparar);
requisitar(200, 'ok', $entrar);
gravarConfig(['chave' => bin2hex(random_bytes(24))] + $config);
requisitar(401, 'sessao', $testar);
gravarConfig($config);
foreach (['ate', 'ultima'] as $prazo) {
    requisitar(200, 'ok', $preparar);
    requisitar(200, 'ok', $entrar);
    $sessaoLocal = "$lab/sess_" . explode('=', $cookie)[1];
    $estado = file_get_contents($sessaoLocal);
    $estado = preg_replace("/$prazo\\|i:[0-9]+;/", "$prazo|i:1;", $estado, 1, $n);
    conferir($n === 1, 'relógio de teste');
    file_put_contents($sessaoLocal, $estado);
    requisitar(401, 'sessao', $testar);
}
echo "OK · HTTP, JSON, CSRF, origem, sessão, limite, configuração, tabela, indisponibilidade e correlação.\n";
