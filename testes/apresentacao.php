<?php
declare(strict_types=1);

function migrarApresentacao(string $banco): void
{
    global $pdo, $lab;
    $pdo->exec("CREATE DATABASE $banco CHARACTER SET utf8mb4");
    $pdo->exec("USE $banco");
    $arquivos = [...glob('entrega/www/00[1-9]_*.sql'), ...glob('entrega/www/01[0-5]_*.sql')];
    conferir(count($arquivos) === 15, 'migrações do pacote de demonstração');
    $sql = implode("\n", array_map(file_get_contents(...), $arquivos));
    file_put_contents("$lab/banco/instalar-apresentacao.sql", $sql);
    importar('instalar-apresentacao');
}

function exportarApresentacao(PDO $pdo, string $arquivo): void
{
    $saida = fopen($arquivo, 'wb');
    fwrite($saida, <<<'SQL'
-- Importe apenas em um banco novo reservado para demonstração, após as migrações 001 a 015.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';
START TRANSACTION;
SET @apresentacao_vazia = (
    (SELECT COUNT(*) FROM agb_migracao WHERE id BETWEEN '001' AND '015') = 15
    AND NOT EXISTS (SELECT 1 FROM agb_conta)
    AND NOT EXISTS (SELECT 1 FROM agb_banca)
    AND NOT EXISTS (SELECT 1 FROM agb_produto)
    AND NOT EXISTS (SELECT 1 FROM agb_regiao WHERE id <> UNHEX('98679eb0a7f643f1a7c602d529cb4b03'))
    AND NOT EXISTS (
        SELECT 1 FROM agb_categoria WHERE id <> UNHEX(SUBSTRING(SHA2(CONCAT('agrobanc:categoria:',nome),256),1,32))
    )
);
SQL);
    fwrite($saida, "\n");
    $tabelas = ['regiao', 'categoria', 'conta', 'banca', 'membro', 'produto', 'produto_referencia',
        'imagem', 'banca_perfil', 'lote', 'estoque', 'movimento', 'oferta', 'oferta_revisao', 'oferta_termos',
        'publicacao', 'venda_direta', 'conversa', 'mensagem', 'intencao', 'pedido', 'compromisso',
        'andamento_pedido', 'transicao_pedido', 'evento_pedido'];
    foreach ($tabelas as $nome) {
        $tabela = "agb_$nome";
        $tipos = array_column($pdo->query("SHOW COLUMNS FROM $tabela")->fetchAll(PDO::FETCH_ASSOC),'Type','Field');
        $colunas = implode(',', array_map(fn(string $coluna) => "`$coluna`", array_keys($tipos)));
        $filtro = match ($nome) {
            'regiao' => " WHERE id=UNHEX('" . e05DemoId('regiao') . "')",
            'categoria' => ' WHERE id IN (SELECT categoria FROM agb_produto_referencia)',
            default => '',
        };
        foreach ($pdo->query("SELECT * FROM $tabela$filtro", PDO::FETCH_ASSOC) as $linha) {
            $valores = [];
            foreach ($linha as $coluna => $valor) {
                $valores[] = match (true) {
                    $valor === null => 'NULL',
                    is_int($valor) => (string)$valor,
                    preg_match('/binary|blob/', $tipos[$coluna]) === 1 => "X'" . bin2hex($valor) . "'",
                    default => $pdo->quote($valor),
                };
            }
            fwrite($saida, "INSERT INTO $tabela ($colunas) SELECT " . implode(',', $valores)
                . " WHERE @apresentacao_vazia=1;\n");
        }
    }
    fwrite($saida, "COMMIT;\nSELECT @apresentacao_vazia AS demonstracao_inserida;\n");
    fclose($saida);
}

$configApresentacao = ['banco'=>'ensaio_apresentacao'];
migrarApresentacao($configApresentacao['banco']);
try {
    importar('demonstracao');
    foreach ($permissoesConta as $tabela => $permissoes) {
        $pdo->exec("GRANT $permissoes ON ensaio_apresentacao.agb_$tabela TO contas@localhost");
    }
    configEnsaio('Contas', $configApresentacao + $cfgDemoConta);

    $compradores = ['marina'=>'Marina Costa', 'caio'=>'Caio Nunes', 'beatriz'=>'Beatriz Lima'];
    $feirantes = ['rita'=>'Rita', 'ana'=>'Ana', 'bia'=>'Bia', 'joao'=>'João', 'lia'=>'Lia', 'ines'=>'Inês'];
    $administracao = ['auditoria-demo'=>'Administração Agrobanc'];
    $credenciais = [];
    $registro = $pdo->prepare('INSERT INTO agb_conta (id,email,nome,senha,ativa) VALUES (LOWER(HEX(RANDOM_BYTES(16))),?,?,?,1)');
    $ativar = $pdo->prepare('UPDATE agb_conta SET senha=?,ativa=1 WHERE id=LOWER(?)');
    $membro = $pdo->prepare("INSERT INTO agb_membro (conta,banca,papel) VALUES (LOWER(?),UNHEX(?),'titular')");
    foreach ($compradores + $feirantes + $administracao as $slug => $nome) {
        $credenciais[$slug] = ['email'=>"$slug@example.invalid", 'senha'=>bin2hex(random_bytes(12))];
        $hash = password_hash($credenciais[$slug]['senha'], PASSWORD_ARGON2ID,
            ['memory_cost'=>32768,'time_cost'=>3,'threads'=>1]);
        if (isset($feirantes[$slug])) {
            $id = e05DemoId("conta-$slug");
            $ativar->execute([$hash,$id]);
            $membro->execute([$id,e05DemoId("banca-$slug")]);
        } else {
            $registro->execute([$credenciais[$slug]['email'],$nome,$hash]);
        }
    }
    $pdo->exec('INSERT INTO agb_venda_direta SELECT oferta_id,revisao FROM agb_publicacao WHERE liberada=1');

    foreach ([
        ['marina','rita','acai',2,'concluido'],
        ['caio','lia','ovos',1,'preparo'],
        ['beatriz','ana','pera',1,'concluido'],
        ['marina','joao','ovos',1,'confirmado'],
    ] as [$slug,$feirante,$produto,$quantidade,$fase]) {
        $cliente = entrarAtendimento($credenciais[$slug]);
        $ofertaDemo = e05DemoId("oferta-$produto-$feirante");
        $idBanca = e05DemoId("banca-$feirante");
        $vendedor = entrarAtendimento($credenciais[$feirante]);
        contaHttp($vendedor,'perfil',['espaco'=>'vendedor','banca'=>$idBanca]);
        $intencaoDemo = revisarE072($cliente,$ofertaDemo,['pacotes'=>$quantidade]);
        $historico = confirmarE072($cliente,$intencaoDemo);
        if ($fase !== 'confirmado') {
            $historico = passoRetirada($vendedor,$historico,'preparar',$idBanca);
        }
        if ($fase === 'concluido') {
            $historico = passoRetirada($vendedor,$historico,'pronto',$idBanca);
            $historico = passoRetirada($vendedor,$historico,'saida',$idBanca);
            $historico = passoRetirada($cliente,$historico,'receber');
            $historico = passoRetirada($vendedor,$historico,'pagamento',$idBanca);
        }
        conferir($historico['fase'] === $fase, "pedido fictício em $fase");
    }

    $cliente = entrarAtendimento($credenciais['marina']);
    $vendedor = entrarAtendimento($credenciais['rita']);
    contaHttp($vendedor,'perfil',['espaco'=>'vendedor','banca'=>e05DemoId('banca-rita')]);
    $canal = contaHttp($cliente,'conversaAbrir',['oferta'=>e05DemoId('oferta-acai-rita')]);
    contaHttp($cliente,'mensagemEnviar',$canal + ['chave'=>bin2hex(random_bytes(16)), 'texto'=>'Oi, Rita! Posso retirar dois pacotes no sábado?']);
    contaHttp($vendedor,'mensagemEnviar',$canal + ['banca'=>e05DemoId('banca-rita'),'chave'=>bin2hex(random_bytes(16)),
        'texto'=>'Pode sim! Separei dois pacotes para você.']);
    entrarAtendimento($credenciais['auditoria-demo']);

    exportarApresentacao($pdo, "$lab/banco/apresentacao.sql");
    migrarApresentacao('ensaio_restaurado');
    importar('apresentacao');
    conferir($pdo->query('SELECT @apresentacao_vazia')->fetchColumn() === 1, 'SQL de apresentação importado');
    importar('apresentacao');
    conferir($pdo->query('SELECT @apresentacao_vazia')->fetchColumn() === 0, 'SQL de apresentação recusa reimportação');
    foreach (['conta'=>10,'produto_referencia'=>3,'venda_direta'=>9,'pedido'=>4,'mensagem'=>2,'operador'=>0] as $tabela=>$total) {
        conferir($pdo->query("SELECT COUNT(*) FROM agb_$tabela")->fetchColumn() === $total, "carga de $tabela restaurada");
    }
    $fases = $pdo->query('SELECT fase FROM agb_andamento_pedido ORDER BY fase')->fetchAll(PDO::FETCH_COLUMN);
    conferir($fases === ['confirmado','preparo','concluido','concluido'], 'fases dos pedidos restauradas');
    foreach (['feira'=>$permissoesFeira,'contas'=>$permissoesConta] as $usuario=>$tabelas) {
        foreach ($tabelas as $tabela=>$privilegios) {
            $pdo->exec("GRANT $privilegios ON ensaio_restaurado.agb_$tabela TO $usuario@localhost");
        }
    }
    configEnsaio('Feira', ['banco'=>'ensaio_restaurado'] + $leitura);
    $feiraDemo = [];
    conferir(count(apiFeira($feiraDemo, '?ordem=preco')['dados']['pares']) === 3, 'feira restaurada por HTTPS');
    $idFixo = e05DemoId('oferta-acai-rita');
    $idRita = e05DemoId('banca-rita');
    $ctx = stream_context_create(['ssl'=>['cafile'=>"$lab/ca.crt"], 'http'=>['header'=>'Cookie: ' . $feiraDemo['cookie']]]);
    $detalheDemo = file_get_contents("$origem/feira/loja.php?id=$idRita&oferta=$idFixo&detalhe=1", false, $ctx);
    conferir(is_string($detalheDemo) && preg_match('/data-par="([a-f0-9]{64})"/', $detalheDemo, $parDemo) === 1,
        'detalhe com comparação das ofertas restauradas');
    $parRestaurado = apiFeira($feiraDemo, '?id=' . $parDemo[1])['dados'];
    apiFeira($feiraDemo, '', 409, intencaoTroca($parRestaurado,1));
    $trocaDemo = apiFeira($feiraDemo, '', 200, intencaoTroca($parRestaurado,2))['dados']['par'];
    conferir($trocaDemo['itens'][0]['id'] === $idFixo && $trocaDemo['itens'][1]['id'] === e05DemoId('oferta-acai-bia'),
        'troca de oferta no detalhe preserva o produto aberto');
    copy('banco/operacao/autorizar_auditoria_demo.sql', "$lab/banco/operador-demo.sql");
    importar('operador-demo');
    conferir($pdo->query('SELECT @autorizacoes_demo')->fetchColumn() === 0, 'auditoria exige chave registrada');
    $validade = $pdo->query('SELECT MIN(fim_utc) FROM agb_oferta_revisao')->fetchColumn();
    if ($destino = getenv('AGROBANC_APRESENTACAO')) {
        conferir(is_dir($destino) && is_writable($destino), 'diretório privado de exportação');
        conferir(copy("$lab/banco/instalar-apresentacao.sql", "$destino/01-instalar-migracoes.sql"), 'migrações reunidas');
        $arquivoSql = "$destino/dados-apresentacao.sql";
        $arquivoAcessos = "$destino/acessos-demonstracao.txt";
        conferir(copy("$lab/banco/apresentacao.sql", $arquivoSql), 'exportação de dados');
        chmod($arquivoSql, 0600);
        $acessos = "Agrobanc — credenciais fictícias para o ensaio\nAmbiente exclusivo de demonstração.\n";
        foreach (['Compradores'=>$compradores,'Feirantes'=>$feirantes,'Administração'=>$administracao] as $perfil=>$contas) {
            $acessos .= "\n$perfil\n";
            foreach ($contas as $slug=>$nome) {
                $acessos .= "$nome — {$credenciais[$slug]['email']} — {$credenciais[$slug]['senha']}\n";
            }
        }
        conferir(file_put_contents($arquivoAcessos, $acessos) !== false, 'exportação de acessos');
        chmod($arquivoAcessos, 0600);
        $sql = "-- Troque BANCO_DEMO, USUARIO_FEIRA e USUARIO_CONTAS.\n";
        $sql .= "-- Execute com operador autorizado a conceder GRANT e confira o host das duas contas MySQL.\n";
        foreach (['USUARIO_FEIRA'=>$permissoesFeira,'USUARIO_CONTAS'=>$permissoesConta] as $usuario=>$tabelas) {
            foreach ($tabelas as $tabela=>$privilegios) {
                $sql .= "GRANT $privilegios ON `BANCO_DEMO`.`agb_$tabela` TO '$usuario'@'localhost';\n";
            }
        }
        conferir(file_put_contents("$destino/permissoes-mysql.sql", $sql) !== false, 'exportação de permissões');
    }
    echo "OK · apresentação · 6 bancas, 3 compradores, 1 conta administrativa, 9 ofertas, 4 pedidos e 2 mensagens. Ofertas válidas ao menos até $validade UTC.\n";
} finally {
    configEnsaio('Feira', $leitura);
    configEnsaio('Contas', $cfgConta);
    $pdo->exec('USE ensaio');
}
