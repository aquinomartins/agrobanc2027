<?php
declare(strict_types=1);

$origemConta = "https://localhost:$porta";
$cfgConta = ['dominio' => "localhost:$porta", 'servidor' => 'localhost', 'porta' => 3306,
    'banco' => 'ensaio', 'usuario' => 'contas', 'senha' => bin2hex(random_bytes(24)),
    'remetente' => 'laboratorio@example.invalid', 'chaves' => true, 'segredo' => bin2hex(random_bytes(32))];
file_put_contents("$lab/publico-privado/Contas/config.php", '<?php return ' . var_export($cfgConta, true) . ';');
$pdo->exec('CREATE USER contas@localhost IDENTIFIED BY ' . $pdo->quote($cfgConta['senha']));
$permissoesConta = [
    'conta' => 'SELECT,INSERT,UPDATE(nome,senha,geracao)',
    'codigo' => 'SELECT,INSERT,DELETE',
    'dispositivo' => 'SELECT,INSERT,UPDATE',
    'chave' => 'SELECT,INSERT,UPDATE(uso,revogada,contador)',
    'membro' => 'SELECT,INSERT',
    'banca' => 'SELECT,INSERT,UPDATE(nome)',
    'operador' => 'SELECT,UPDATE(revogado)',
    'limite' => 'SELECT,INSERT,UPDATE',
    'evento_acesso' => 'SELECT,INSERT',
    'direito' => 'SELECT,INSERT,UPDATE',
    'regiao' => 'SELECT,INSERT,UPDATE(ativa)',
    'categoria' => 'SELECT,INSERT',
    'classificacao_banca' => 'SELECT,INSERT,UPDATE(categoria,origem)',
    'produto' => 'SELECT,INSERT',
    'produto_referencia' => 'SELECT,INSERT',
    'banca_perfil' => 'SELECT,INSERT,UPDATE(retirada,avatar,estado,regiao)',
    'imagem' => 'SELECT,INSERT,DELETE',
    'lote' => 'SELECT,INSERT',
    'estoque' => 'SELECT,INSERT,UPDATE(saldo,comprometido)',
    'movimento' => 'SELECT,INSERT',
    'oferta' => 'SELECT,INSERT',
    'publicacao' => 'SELECT,INSERT,UPDATE(revisao,liberada,retirada_utc,minimo,recado)',
    'oferta_revisao' => 'SELECT,INSERT',
    'oferta_termos' => 'SELECT,INSERT',
    'oferta_catalogo' => 'SELECT,INSERT',
    'oferta_arquivada' => 'SELECT,INSERT',
    'acao_catalogo' => 'SELECT,INSERT',
    'comparacao' => 'SELECT',
    'exposicao' => 'SELECT',
    'favorito' => 'SELECT,INSERT,DELETE',
    'seguimento' => 'SELECT,INSERT,DELETE',
    'preferencia_feira' => 'SELECT,INSERT,UPDATE(estatistica)',
    'conversa' => 'SELECT,INSERT,UPDATE(ultima)',
    'mensagem' => 'SELECT,INSERT',
    'venda_direta' => 'SELECT,INSERT',
    'intencao' => 'SELECT,INSERT',
    'pedido' => 'SELECT,INSERT',
    'compromisso' => 'SELECT,INSERT,UPDATE(estado)',
    'andamento_pedido' => 'SELECT,INSERT,UPDATE(fase,pagamento,versao)',
    'transicao_pedido' => 'SELECT,INSERT',
    'caso' => 'SELECT,INSERT,UPDATE(responsavel,status)',
    'caso_evento' => 'SELECT,INSERT',
    'ocorrencia_estoque' => 'SELECT,INSERT,UPDATE(conferida)',
    'devolucao_quarentena' => 'SELECT,INSERT',
    'evento_pedido' => 'SELECT,INSERT,UPDATE(processado,adiamento,tentativas)',
    'alerta' => 'SELECT,INSERT,UPDATE(estado,teto,verificada)',
    'preferencia_regiao' => 'SELECT,INSERT,UPDATE(regiao)',
    'aviso' => 'SELECT,INSERT,UPDATE(lido)',
    'rotina_aviso' => 'SELECT,UPDATE(ultima,duracao_ms,tratados,falhas,alertas)',
    'busca_abastecimento' => 'SELECT',
    'mecanismo_versao' => 'SELECT,INSERT,UPDATE(analista,ensaio,aprovador,assinatura,parecer)',
    'mecanismo_vigente' => 'SELECT,UPDATE(ativa,anterior,revisao)',
    'mecanismo_evento' => 'SELECT,INSERT',
];
foreach ($permissoesConta as $nome => $permissoes) {
    $pdo->exec("GRANT $permissoes ON ensaio.agb_$nome TO contas@localhost");
}
$contasDb = new PDO("$dsn;dbname=ensaio", 'contas', $cfgConta['senha']);
recusar(fn() => $contasDb->exec("UPDATE agb_evento_acesso SET motivo='teste'"), PDOException::class);
recusar(fn() => $contasDb->exec("UPDATE agb_operador SET papel='acessos'"), PDOException::class);
recusar(fn() => $contasDb->exec('UPDATE agb_membro SET ativo=1'), PDOException::class);

function contaHttp(array &$cliente, string $acao, array $campos = [], int $status = 200, array $opcoes = []): array
{
    global $lab, $origemConta;
    $post = $acao !== 'estado';
    $headers = ['Content-Type: application/json', 'Origin: ' . ($opcoes['origem'] ?? $origemConta),
        'X-CSRF-Token: ' . ($opcoes['csrf'] ?? $cliente['csrf'] ?? '')];
    $cookies = array_filter([$cliente['cookie'] ?? null,$opcoes['cookieFeira'] ?? null,
        ($opcoes['lembrar'] ?? false) ? ($cliente['lembranca'] ?? null) : null]);
    if ($cookies) {
        $headers[] = 'Cookie: ' . implode('; ',$cookies);
    }
    $ctx = stream_context_create(['ssl' => ['cafile' => "$lab/ca.crt"], 'http' => [
        'method' => $post ? 'POST' : 'GET', 'ignore_errors' => true, 'header' => $headers,
        'content' => $post ? json_encode(['acao' => $acao] + $campos, JSON_THROW_ON_ERROR) : '',
    ]]);
    $url = "$origemConta/feira/acesso.php" . (in_array($acao,['foto','publicarProduto'],true) ? '?foto=1' : '');
    $corpo = file_get_contents($url, false, $ctx);
    $h = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
    $resp = json_decode($corpo, true, 12, JSON_THROW_ON_ERROR);
    conferir(str_contains($h[0], " $status "), "conta $acao esperava $status, $h[0] " . ($resp['erro'] ?? ''));
    if (isset($opcoes['erro'])) {
        conferir(($resp['erro'] ?? null) === $opcoes['erro'] && preg_match('/^[a-f0-9]{24}$/D', $resp['ref'] ?? ''),
            'código e referência do erro de ' . $acao);
    }
    foreach ($h as $linha) {
        if (preg_match('/^Set-Cookie: (__Host-agrobanc-dispositivo=[^;]+);/i',$linha,$lembrado)) {
            conferir(stripos($linha,'secure') && stripos($linha,'httponly') && stripos($linha,'samesite=lax')
                && !stripos($linha,'domain='),'cookie de dispositivo restrito');
            $cliente['lembranca'] = $lembrado[1];
        }
        if (preg_match('/^Set-Cookie: (__Host-agrobanc=[^;]+)/i', $linha, $partes)) {
            conferir(stripos($linha, 'secure') && stripos($linha, 'httponly') && stripos($linha, 'samesite=lax')
                && !stripos($linha, 'domain='), 'cookie restrito');
            $cliente['cookie'] = $partes[1];
        }
    }
    $cliente['csrf'] = $resp['csrf'] ?? $cliente['csrf'] ?? '';
    return $resp['dados'] ?? [];
}
function codigoCaixa(): string
{
    global $lab;
    conferir(preg_match('~#(?:confirmar|redefinir)/([a-f0-9]{64})~', file_get_contents("$lab/caixa.txt"), $m) === 1, 'correio local');
    return $m[1];
}
$um = $dois = [];
$email = 'feirante@example.invalid';
$senhaConta = bin2hex(random_bytes(20));
$login = ['email' => $email, 'senha' => $senhaConta];
contaHttp($um, 'estado');
contaHttp($um, 'cadastro', compact('email'), 403, ['origem' => 'https://outro.invalid']);
contaHttp($um, 'cadastro', compact('email'), 403, ['csrf' => 'invalido']);
contaHttp($um, 'cadastro', compact('email'));
$codigo = codigoCaixa();
$pdo->exec('UPDATE agb_codigo SET expira=UTC_TIMESTAMP()');
$cad = ['nome' => 'Banca de ensaio', 'senha' => $senhaConta];
contaHttp($um, 'confirmar', compact('codigo') + $cad, 410);
contaHttp($um, 'cadastro', compact('email'));
$codigo = codigoCaixa();
contaHttp($um, 'confirmar', compact('codigo') + $cad);
$primeiroEstado = contaHttp($um,'estado');
conferir($primeiroEstado['email']===$email && $primeiroEstado['bancaPropria'],'cadastro entra e cria uma banca própria');
$repetirCadastro = [];
contaHttp($repetirCadastro,'estado');
contaHttp($repetirCadastro,'confirmar',compact('codigo')+$cad,410);
contaHttp($repetirCadastro,'cadastro',compact('email'));
contaHttp($repetirCadastro,'cadastro',compact('email'),429);
contaHttp($um,'sair');
$antes = $um['cookie'];
contaHttp($um,'entrar',['senha'=>bin2hex(random_bytes(12))]+$login,401);
contaHttp($um,'entrar',$login);
conferir($antes!==$um['cookie'],'renovação no login');
$estado = contaHttp($um, 'estado');
conferir($estado['email'] === $email && !$estado['operador'] && count($estado['bancas'])===1, 'banca própria sem elevação administrativa');
contaHttp($um, 'perfil', ['espaco' => 'administracao'], 403);
contaHttp($um, 'auditoria', [], 403);
$uid = $pdo->query('SELECT id FROM agb_conta WHERE email=' . $pdo->quote($email))->fetchColumn();
$pdo->exec("INSERT INTO agb_membro VALUES ('$uid', @b1, 'titular', 1)");
$propria = $pdo->query('SELECT HEX(@b1)')->fetchColumn();
$outra = $pdo->query('SELECT HEX(@b2)')->fetchColumn();
$perfil = ['espaco' => 'vendedor', 'banca' => $propria];
contaHttp($um, 'perfil', $perfil);
contaHttp($um, 'renomear', $perfil + $cad);
conferir(contaHttp($um, 'banca', $perfil)['nome'] === $cad['nome'], 'titular edita própria banca');
conferir($pdo->query('SELECT estado FROM agb_banca_perfil WHERE banca=@b1')->fetchColumn() === 'habilitada', 'nome mantém banca habilitada');
$pdo->exec("UPDATE agb_banca_perfil SET estado='habilitada' WHERE banca=@b1");
$pdo->exec('UPDATE agb_publicacao SET liberada=1 WHERE oferta_id=@o');
foreach (['perfil', 'banca', 'renomear'] as $operacao) {
    contaHttp($um, $operacao, ['banca' => $outra] + $perfil + $cad, 403);
}
$pdo->exec('UPDATE agb_membro SET ativo=0');
contaHttp($um, 'banca', $perfil, 403);
conferir(contaHttp($um, 'estado')['espaco'] === 'comprador', 'perda imediata de vínculo');
contaHttp($um, 'solicitar', ['tipo' => 'acesso'] + $login);
contaHttp($dois, 'estado');
contaHttp($dois, 'entrar', $login);
$dispositivo = contaHttp($dois, 'estado')['dispositivos'];
$alvo = array_values(array_filter($dispositivo, fn($s) => $s['atual']))[0]['id'];
contaHttp($um, 'revogar', ['id' => $alvo] + $login);
contaHttp($dois, 'nome', $cad, 401);
contaHttp($dois, 'entrar', $login);
$pdo->exec('UPDATE agb_dispositivo SET visto=UTC_TIMESTAMP()-INTERVAL 31 MINUTE WHERE id<>' . $pdo->quote($estado['dispositivos'][0]['id']));
contaHttp($dois, 'nome', $cad, 401);
contaHttp($dois, 'recuperar', compact('email'));
$redefinir = ['codigo' => codigoCaixa(), 'senha' => bin2hex(random_bytes(16))];
contaHttp($dois, 'redefinir', $redefinir);
contaHttp($dois, 'redefinir', $redefinir, 410);
contaHttp($um, 'nome', $cad, 401);
contaHttp($um, 'entrar', $login, 401);
$login['senha'] = $redefinir['senha'];
contaHttp($um, 'entrar', $login);
contaHttp($um, 'sair');
conferir(!isset(contaHttp($um, 'estado')['nome']), 'saída');
// Prova expirada e prova ausente em sessões isoladas, sem depender do relógio de parede.
contaHttp($um, 'opcoes', ['uso' => 'entrar']);
$arquivo = "$lab/sess_" . explode('=', $um['cookie'])[1];
$conteudo = preg_replace('/"ate";i:[0-9]+;/', '"ate";i:1;', file_get_contents($arquivo), 1, $n);
conferir($n === 1, 'expiração de desafio');
file_put_contents($arquivo, $conteudo);
contaHttp($um, 'provar', ['uso' => 'entrar'], 403);
contaHttp($um, 'provar', ['uso' => 'entrar'], 403);
$terceiro = [];
$outraConta = ['email' => 'compradora@example.invalid', 'senha' => bin2hex(random_bytes(20))];
contaHttp($terceiro, 'estado');
contaHttp($terceiro, 'cadastro', ['email' => $outraConta['email']]);
contaHttp($terceiro, 'confirmar', ['codigo' => codigoCaixa(), 'nome' => 'Compradora'] + $outraConta);
$pedidoPrivacidade = contaHttp($terceiro, 'solicitar', ['tipo' => 'correcao'] + $outraConta)['protocolo'];
$direitos = contaHttp($terceiro, 'estado')['direitos'];
conferir(count($direitos) === 1 && $direitos[0]['id'] === $pedidoPrivacidade, 'escopo de privacidade');
contaHttp($terceiro, 'solicitacoes', [], 403);
contaHttp($terceiro, 'responder', ['id' => $pedidoPrivacidade], 403);
$pdo->exec('UPDATE agb_dispositivo SET criado=UTC_TIMESTAMP()-INTERVAL 13 HOUR WHERE revogado IS NULL');
contaHttp($terceiro, 'nome', $cad, 401);
$registros = json_encode($pdo->query('SELECT * FROM agb_evento_acesso')->fetchAll());
foreach ([$email, $login['senha'], $senhaConta, $redefinir['codigo']] as $segredo) {
    conferir(!str_contains($registros . file_get_contents("$lab/api.log"), $segredo), 'auditoria sem segredos');
}
echo "OK · E03 · e-mail local, cadastro, expiração, CSRF, limites, perfil, isolamento, recuperação e revogação.\n";
