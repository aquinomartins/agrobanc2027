<?php
declare(strict_types=1);

function intencaoTroca(array $par, int $posicao): array
{
    return ['evento' => 'trocar', 'chave' => bin2hex(random_bytes(16)), 'posicao' => $posicao,
        'mantida' => $par['itens'][2-$posicao]['id'], 'substituida' => $par['itens'][$posicao-1]['id']]
        + array_intersect_key($par, array_flip(['contexto','id','revisao','token']));
}

foreach ($permissoesConta as $tabela => $privilegios) {
    $pdo->exec("GRANT $privilegios ON ensaio_ficticio.agb_$tabela TO contas@localhost");
}
$cfgDemoConta = ['banco' => 'ensaio_ficticio'] + $cfgConta;
function configEnsaio(string $modulo, array $cfg): void
{
    global $lab;
    file_put_contents("$lab/publico-privado/$modulo/config.php", '<?php return ' . var_export($cfg, true) . ';');
}
configEnsaio('Contas', $cfgDemoConta);
try {
    $visitante = $compradora = $sessaoDescoberta = [];
    $loginE06 = ['email' => 'compradora-e06@example.invalid','senha' => bin2hex(random_bytes(18))];
    contaHttp($compradora, 'estado');
    contaHttp($compradora, 'cadastro', ['email' => $loginE06['email']]);
    contaHttp($compradora, 'confirmar', ['nome' => 'Compradora de teste','senha' => $loginE06['senha'],'codigo' => codigoCaixa()]);
    contaHttp($visitante, 'estado');
    $q = '?q=acai&preferencia=sabado';
    $par = apiFeira($sessaoDescoberta, $q)['dados']['pares'][0];
    [$rita,$ana] = $par['itens'];
    conferir($rita['id'] === e05DemoId('oferta-acai-rita') && $ana['id'] === e05DemoId('oferta-acai-ana')
        && $par['analise']['economia'] === 500 && $par['analise']['decimosPercentuais'] === 217, 'T01 base do desenho');
    $salvar = ['id' => $ana['id'], 'revisao' => $ana['revisao'], 'ativo' => true];
    contaHttp($visitante, 'favorito', $salvar, 401);
    contaHttp($compradora, 'favorito', ['revisao' => 99] + $salvar, 409);
    contaHttp($compradora, 'favorito', $salvar);
    conferir(count(contaHttp($compradora, 'favorito', $salvar)['favoritos']) === 1, 'salvar uma única vez');
    $seguir = ['id' => $rita['banca'],'ativo' => true];
    conferir(count(contaHttp($compradora, 'seguir', $seguir)['bancas']) === 1, 'seguir a loja');
    contaHttp($compradora, 'bancaPainel', ['banca' => $rita['banca']], 403);
    contaHttp($compradora, 'estatistica', ['valor' => 'total']);
    $simultanea = [];
    $baseDisputa = apiFeira($simultanea, $q)['dados']['pares'][0];
    $multi = curl_multi_init();
    $requisicoes = [];
    foreach ([1,2] as $lado) {
        $req = curl_init("$origem/feira/feira.php");
        curl_setopt_array($req, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_CAINFO => "$lab/ca.crt",
            CURLOPT_TIMEOUT => 8, CURLOPT_HTTPHEADER => ['Origin: ' . $origem,'Content-Type: application/json','Cookie: ' . $simultanea['cookie']],
            CURLOPT_POSTFIELDS => json_encode(intencaoTroca($baseDisputa, $lado), JSON_THROW_ON_ERROR)]);
        curl_multi_add_handle($multi, $req);
        $requisicoes[] = $req;
    }
    do {
        conferir(curl_multi_exec($multi, $ativas) === CURLM_OK, 'requisições concorrentes');
        if ($ativas) curl_multi_select($multi, 0.1);
    } while ($ativas);
    $status = [];
    foreach ($requisicoes as $req) {
        $status[] = curl_getinfo($req, CURLINFO_RESPONSE_CODE);
        curl_multi_remove_handle($multi, $req);
    }
    sort($status);
    conferir($status === [200,409] && apiFeira($simultanea,$q)['dados']['pares'][0]['revisao'] === 2,
        'duas gravações simultâneas avançam uma única revisão');
    $saldoAntes = $pdo->query('SELECT SUM(saldo) FROM agb_estoque')->fetchColumn();
    $pedido = intencaoTroca($par, 2);
    apiFeira($sessaoDescoberta, '', 403, ['token' => str_repeat('0',64)] + $pedido);
    $resultado = apiFeira($sessaoDescoberta, '', 200, $pedido)['dados'];
    $troca = $resultado['par'];
    conferir($troca['itens'][0] === $rita && $troca['itens'][1]['id'] === e05DemoId('oferta-acai-bia')
        && $troca['id'] !== $par['id'] && $troca['revisao'] === 2 && $troca['contexto'] === $par['contexto']
        && $troca['analise']['economia'] === 200 && $troca['analise']['decimosPercentuais'] === 87, 'T09 Rita e Bia');
    conferir(apiFeira($sessaoDescoberta, '', 200, $pedido)['dados'] === $resultado, 'resposta perdida recuperável');
    apiFeira($sessaoDescoberta, '', 409, intencaoTroca($par,1));
    apiFeira($sessaoDescoberta, '', 409, ['mantida' => $ana['id']] + $pedido);
    apiFeira($sessaoDescoberta, '?id=' . $par['id'], 409);
    conferir(apiFeira($sessaoDescoberta, $q)['dados']['pares'][0] === $troca, 'retorno conserva a revisão e os filtros');
    $volta = apiFeira($sessaoDescoberta, '', 200, intencaoTroca($troca,2))['dados'];
    conferir($volta['resultado'] === 'trocada' && $volta['par']['itens'] === $par['itens']
        && $volta['par']['revisao'] === 3, 'T10 volta à Ana com Rita mantida');
    $proxima = apiFeira($sessaoDescoberta, '', 200, intencaoTroca($volta['par'],2))['dados']['par'];
    conferir($proxima['itens'] === $troca['itens'] && $proxima['revisao'] === 4, 'T10 o ciclo continua na revisão seguinte');
    $outra = [];
    $par1 = apiFeira($outra, $q)['dados']['pares'][0];
    $lado1 = apiFeira($outra, '', 200, intencaoTroca($par1,1))['dados']['par'];
    conferir($lado1['itens'][1] === $ana && $lado1['itens'][0]['id'] === e05DemoId('oferta-acai-bia'), 'troca na primeira posição');
    $pausar = $pdo->prepare('UPDATE agb_publicacao SET liberada=? WHERE oferta_id=UNHEX(?)');
    $pausar->execute([0,$ana['id']]);
    $lista = contaHttp($compradora, 'colecao');
    conferir($lista['favoritos'][0]['id'] === $ana['id'] && !$lista['favoritos'][0]['disponivel']
        && $lista['estatistica'] === 'total', 'favorito encerrado e preferência persistente');
    apiFeira($outra, '', 409, intencaoTroca($lado1,1));
    $pausar->execute([1,$ana['id']]);
    conferir(!contaHttp($compradora,'favorito',['ativo' => false]+$salvar)['favoritos']
        && !contaHttp($compradora,'seguir',['ativo' => false]+$seguir)['bancas'], 'desfazer relações pessoais');
    conferir($saldoAntes === $pdo->query('SELECT SUM(saldo) FROM agb_estoque')->fetchColumn(), 'saldo preservado');
    echo "OK · E06 HTTPS · duas posições, revisão, repetição, ciclo, favoritos, seguimento, acesso e saldo.\n";
} finally {
    configEnsaio('Contas', $cfgConta);
}
