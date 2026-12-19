<?php
declare(strict_types=1);

function apiFeira(array &$cliente, string $consulta = '', int $esperado = 200, ?array $post = null, ?string $origemPost = null): array
{
    global $lab, $origem;
    $h = isset($cliente['cookie']) ? ['Cookie: ' . $cliente['cookie']] : [];
    if ($post !== null) {
        $h[] = 'Origin: ' . ($origemPost ?? $origem);
        $h[] = 'Content-Type: application/json';
    }
    $ctx = stream_context_create(['ssl' => ['cafile' => "$lab/ca.crt"], 'http' => [
        'method' => $post !== null ? 'POST' : 'GET', 'ignore_errors' => true, 'header' => $h,
        'content' => $post === null ? '' : json_encode($post, JSON_THROW_ON_ERROR),
    ]]);
    $corpo = file_get_contents("$origem/feira/feira.php$consulta", false, $ctx);
    $headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
    conferir(str_contains($headers[0], " $esperado "), "API feira $consulta esperava $esperado, $headers[0]");
    foreach ($headers as $linha) {
        if (preg_match('/^Set-Cookie: (__Host-agrobanc-feira=[a-f0-9]{32});/i', $linha, $m)) {
            conferir(str_contains(strtolower($linha), 'samesite=strict') && stripos($linha, 'HttpOnly') !== false
                && stripos($linha, 'secure') !== false && stripos($linha, 'domain=') === false, 'cookie analítico isolado');
            $cliente['cookie'] = $m[1];
        }
    }
    if ($esperado === 204) {
        return [];
    }
    return json_decode($corpo, true, 24, JSON_THROW_ON_ERROR);
}

$clienteComparacao = $visitanteComparacao = [];
$real = apiFeira($clienteComparacao, '?q=acai&ordem=preco')['dados'];
conferir(count($real['pares']) === 1 && count($real['pares'][0]['itens']) === 2, 'API base com duas bancas');
$parAuditavel = $real['pares'][0]['id'];
conferir(str_contains(paginaFeira('?q=acai&ordem=preco'), 'data-par=')
    && apiFeira($clienteComparacao, '?id=' . $parAuditavel)['dados'] === $real['pares'][0], 'mesmo par e revisão');
conferir(!isset($real['motivos'], $real['pares'][0]['sessao']) && !str_contains(json_encode($real), 'email'),
    'ocultar identificador de sessão e razões privadas');
contaHttp($estranho, 'comparacaoAuditar', ['id' => $parAuditavel], 401);
apiFeira($visitanteComparacao, '?id=' . $parAuditavel, 404);
apiFeira($clienteComparacao, '?quantidade=1000', 400);
apiFeira($clienteComparacao, '?dia[]=7', 400);
$contagem = $pdo->prepare('SELECT COUNT(*) FROM agb_exposicao WHERE comparacao=UNHEX(?)');
$contagem->execute([$parAuditavel]);
conferir($contagem->fetchColumn() === 0, 'consulta não registra card visível');
$eventoVista = ['id' => $parAuditavel, 'posicao' => 1, 'evento' => 'visivel'];
apiFeira($clienteComparacao, '', 403, $eventoVista, 'https://outro.invalid');
apiFeira($visitanteComparacao, '', 404, $eventoVista);
apiFeira($clienteComparacao, '', 400, ['posicao' => 3] + $eventoVista);
apiFeira($clienteComparacao, '', 204, $eventoVista);
apiFeira($clienteComparacao, '', 204, $eventoVista);
$contagem->execute([$parAuditavel]);
conferir($contagem->fetchColumn() === 1, 'deduplicação de exposição efetiva');
$pdo->exec('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=@o');
apiFeira($clienteComparacao, '?id=' . $parAuditavel, 409);
apiFeira($clienteComparacao, '', 409, ['evento' => 'abrir'] + $eventoVista);
conferir(count(apiFeira($clienteComparacao, '?q=acai')['dados']['pares'][0]['itens']) === 1, 'uma banca após pausa');
$pdo->exec('UPDATE agb_publicacao SET liberada=1 WHERE oferta_id=@o');

foreach (['agb_publicacao','agb_oferta_revisao','agb_oferta','agb_lote','agb_produto','agb_banca','agb_regiao',
    'agb_banca_perfil','agb_oferta_termos','agb_estoque','agb_imagem','agb_venda_direta','agb_ocorrencia_estoque','agb_categoria','agb_produto_referencia','agb_classificacao_banca','agb_oferta_catalogo','agb_oferta_arquivada'] as $tabela) {
    $pdo->exec("GRANT SELECT ON ensaio_ficticio.$tabela TO feira@localhost");
}
$pdo->exec("GRANT SELECT, INSERT, UPDATE ON ensaio_ficticio.agb_descoberta TO feira@localhost");
$pdo->exec('GRANT SELECT, INSERT, UPDATE(zero,uma,varias,sem_estoque) ON ensaio_ficticio.agb_busca_abastecimento TO feira@localhost');
$pdo->exec("GRANT SELECT, INSERT ON ensaio_ficticio.agb_troca TO feira@localhost");
foreach (['agb_comparacao','agb_exposicao'] as $tabela) {
    $pdo->exec("GRANT SELECT, INSERT ON ensaio_ficticio.$tabela TO feira@localhost");
}

function e05DemoId(string $slug): string
{
    return strtoupper(substr(hash('sha256', 'agrobanc-e04:' . $slug), 0, 32));
}

$cfgDemoFeira = ['banco' => 'ensaio_ficticio'] + $leitura;
file_put_contents("$lab/publico-privado/Feira/config.php", '<?php return ' . var_export($cfgDemoFeira, true) . ';');
$pdo->exec('USE ensaio_ficticio');
try {
    $demo = [];
    require __DIR__ . '/trocas.php';
    $todos = apiFeira($demo, '?ordem=preco')['dados'];
    conferir(count($todos['pares']) === 3, 'três produtos pela API');
    $acai = apiFeira($demo, '?q=acai&semAcucar=1')['dados'];
    conferir(count($acai['pares'][0]['itens']) === 1 && $acai['pares'][0]['analise'] === null
        && $acai['pares'][0]['itens'][0]['banca'] === e05DemoId('banca-rita'), 'açúcar desconhecido excluído');
    $motivos = $pdo->prepare('SELECT motivos FROM agb_comparacao WHERE id=UNHEX(?)');
    $motivos->execute([$acai['pares'][0]['id']]);
    conferir((json_decode($motivos->fetchColumn(), true)[e05DemoId('oferta-acai-ana')]['motivo'] ?? '') === 'acucar_desconhecido',
        'motivo disponível por ID e separado da API');
    $unica = apiFeira($demo, '?q=acai&dia=7&semAcucar=1&unidade=g&quantidade=1000&precoMax=23')['dados'];
    conferir(count($unica['pares'][0]['itens']) === 1, 'restrições combinadas');
    $nada = apiFeira($demo, '?q=acai&variedade=Williams')['dados'];
    conferir(!$nada['pares'] && !$nada['pendentes'] && count($nada['conjuntos']) === 1, 'variedade incompatível');
    $nadaRegiao = apiFeira($demo, '?regiao=' . str_repeat('f', 32))['dados'];
    conferir(!$nadaRegiao['pares'], 'não ampliar a seleção de região');
    $pdo->prepare("UPDATE agb_oferta_termos SET modalidade='entrega_a_combinar' WHERE oferta=UNHEX(?)")
        ->execute([e05DemoId('oferta-acai-ana')]);
    $frete = apiFeira($demo, '?q=acai&modalidade=entrega')['dados'];
    conferir(!$frete['pares'] && count($frete['pendentes']) === 1
        && $frete['pendentes'][0]['total'] === null, 'sem ranking por total entregue');
    $pdo->prepare('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=UNHEX(?)')->execute([e05DemoId('oferta-ovos-ines')]);
    $ovos = apiFeira($demo, '?q=ovos&ordem=preco')['dados']['pares'][0];
    conferir($ovos['analise']['economia'] === 400 && $ovos['analise']['decimosPercentuais'] === 200
        && $ovos['itens'][0]['referencia'] === 'dúzia', 'T02 economia por dúzia');
    $pdo->prepare('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=UNHEX(?)')->execute([e05DemoId('oferta-pera-joao')]);
    $sabado = apiFeira($demo, '?q=pera&dia=7')['dados']['pares'][0];
    $prefere = apiFeira($demo, '?q=pera&preferencia=sabado')['dados']['pares'][0];
    conferir(count($sabado['itens']) === 1 && !$sabado['analise'] && count($prefere['itens']) === 2, 'T06 exigência e preferência');
    $pdo->prepare('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=UNHEX(?)')->execute([e05DemoId('oferta-acai-bia')]);
    $pdo->prepare('UPDATE agb_lote SET conteudo=600 WHERE id=UNHEX(?)')->execute([e05DemoId('lote-acai-rita')]);
    $p = $pdo->prepare('UPDATE agb_oferta_revisao SET preco_centavos=? WHERE oferta_id=UNHEX(?)');
    $p->execute([1200, e05DemoId('oferta-acai-rita')]);
    $p->execute([2100, e05DemoId('oferta-acai-ana')]);
    $gasto = apiFeira($demo, '?q=acai&unidade=g&quantidade=1000&ordem=preco')['dados']['pares'][0]['itens'];
    conferir($gasto[0]['unitario'] === 2000 && $gasto[0]['total'] === 2400 && $gasto[0]['pacotes'] === 2
        && $gasto[1]['total'] === 2100, 'T04 preço de referência e desembolso distintos');

    $l = $pdo->prepare('UPDATE agb_lote SET conteudo=? WHERE id=UNHEX(?)');
    $l->execute([3000, e05DemoId('lote-acai-rita')]);
    $l->execute([3000, e05DemoId('lote-acai-ana')]);
    $p->execute([2100, e05DemoId('oferta-acai-rita')]);
    $p->execute([2102, e05DemoId('oferta-acai-ana')]);
    $quase = apiFeira($demo, '?q=acai&ordem=preco')['dados']['pares'][0]['analise'];
    conferir($quase['subcentavo'] && $quase['diferencaExata'][0] < $quase['diferencaExata'][1]
        && str_contains(paginaFeira('?q=acai&ordem=preco'), 'menor que um centavo'), 'T08 diferença subcentavo');

    echo json_encode([
        'E05 API' => [
            'duas' => ['id' => $real['pares'][0]['id'], 'criterio' => $real['pares'][0]['criterio'], 'analise' => $real['pares'][0]['analise']],
            'variedade incompatível' => $nada, 'frete ausente' => ['total' => $frete['pendentes'][0]['total'], 'pares' => []],
            'uma' => ['itens' => count($sabado['itens']), 'analise' => $sabado['analise']],
            'zero' => ['resultados' => count($nadaRegiao['pares'])],
        ],
    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n";
} finally {
    $pdo->exec("UPDATE agb_publicacao SET liberada=1");
    $pdo->prepare("UPDATE agb_oferta_termos SET modalidade='retirada' WHERE oferta=UNHEX(?)")->execute([e05DemoId('oferta-acai-ana')]);
    foreach (['ana' => 1800,'rita' => 2300] as $b => $preco) {
        $pdo->prepare('UPDATE agb_lote SET conteudo=1000 WHERE id=UNHEX(?)')->execute([e05DemoId("lote-acai-$b")]);
        $pdo->prepare('UPDATE agb_oferta_revisao SET preco_centavos=? WHERE oferta_id=UNHEX(?)')->execute([$preco,e05DemoId("oferta-acai-$b")]);
    }
    $pdo->exec('USE ensaio');
    file_put_contents("$lab/publico-privado/Feira/config.php", '<?php return ' . var_export($leitura, true) . ';');
}

echo "OK · E05 · API, filtros, versões, condições, registro por ID e exposição.\n";
