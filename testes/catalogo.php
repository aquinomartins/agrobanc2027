<?php
declare(strict_types=1);

function chaveCatalogo(): string
{
    return bin2hex(random_bytes(16));
}
function mudarCatalogo(array &$cliente, string $acao, array $campos, int $status = 200): array
{
    return contaHttp($cliente, $acao, $campos + ['chaveEnvio' => chaveCatalogo()], $status);
}
function fotoCatalogo(string $uso, string $id, int $status): string
{
    global $lab, $origem;
    $ctx = stream_context_create(['ssl' => ['cafile' => "$lab/ca.crt"], 'http' => ['ignore_errors' => true]]);
    $bytes = file_get_contents("$origem/feira/foto.php?uso=$uso&id=$id", false, $ctx);
    $cabecalhos = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
    conferir(str_contains($cabecalhos[0], " $status "), 'mídia pública ' . $cabecalhos[0]);
    if ($status === 200) {
        conferir(str_contains(implode("\n", $cabecalhos), 'image/webp') && getimagesizefromstring($bytes)[2] === IMAGETYPE_WEBP,
            'derivado WebP');
    }
    return $bytes;
}

$m = [];
$mailModeracao = 'modera@example.invalid';
$contaModeracao = ['email' => $mailModeracao, 'senha' => chaveCatalogo()];
contaHttp($m, 'estado');
contaHttp($m, 'cadastro', ['email' => $mailModeracao]);
contaHttp($m, 'confirmar', ['codigo' => codigoCaixa(), 'nome' => 'Moderação'] + $contaModeracao);
mudarCatalogo($m, 'regiao', ['nome' => 'Região proibida'], 403);

// A prova WebAuthn da E03 é exercitada separadamente no Chromium. A sessão deste caso de integração
// usa uma aprovação fictícia da base descartável para verificar rotas administrativas também na CI sem navegador.
$idModeracao = $pdo->query('SELECT id FROM agb_conta WHERE email=' . $pdo->quote($mailModeracao))->fetchColumn();
$chaveModeracao = chaveCatalogo();
$versaoModeracao = strtoupper(chaveCatalogo());
$pdo->prepare("INSERT INTO agb_chave (id,conta,credencial,publica,contador,sincronizavel,nome)
    VALUES (?,?,?, 'fixture', 0, 0, 'Laboratório')")->execute([$chaveModeracao, $idModeracao, random_bytes(32)]);
$pdo->prepare("INSERT INTO agb_operador (conta,chave,papel,valido_ate,versao)
    VALUES (?,?,'moderacao',UTC_TIMESTAMP()+INTERVAL 10 MINUTE,UNHEX(?))")
    ->execute([$idModeracao, $chaveModeracao, $versaoModeracao]);
$sessaoModerador = "$lab/sess_" . explode('=', $m['cookie'])[1];
$elevar = ['chave' => $chaveModeracao, 'papel' => 'moderacao', 'versao' => $versaoModeracao, 'ate' => time()+300];
$conteudoSessao = file_get_contents($sessaoModerador);
conferir(str_contains($conteudoSessao, 'espaco|s:9:"comprador";'), 'sessão de moderação no laboratório');
file_put_contents($sessaoModerador, str_replace('espaco|s:9:"comprador";', 'espaco|s:13:"administracao";', $conteudoSessao)
    . 'admin|' . serialize($elevar));

$regiaoE04 = mudarCatalogo($m, 'regiao', ['nome' => 'Região de ensaio E04'])['id'];
$categoriaE04 = mudarCatalogo($m, 'categoria', ['nome' => 'Polpas de teste', 'unidade' => 'g', 'acucar' => 1])['id'];
$produtoE04 = mudarCatalogo($m, 'referencia', ['nome' => 'Polpa de açaí E04', 'categoria' => $categoriaE04])['id'];
conferir(count(contaHttp($m, 'catalogoAdmin')['produtos']) === 1, 'produto pela moderação');
$feirante = [];
contaHttp($feirante, 'estado');
contaHttp($feirante, 'entrar', $outraConta);
$bancaE04 = mudarCatalogo($feirante, 'bancaSolicitar', ['regiao' => $regiaoE04,
    'nome' => 'Banca E04', 'ponto' => 'Portão da feira'])['id'];
$perfilE04 = ['banca' => $bancaE04, 'espaco' => 'vendedor'];
contaHttp($feirante, 'perfil', $perfilE04);
$painelE04 = contaHttp($feirante, 'bancaPainel', $perfilE04);
conferir($painelE04['perfil']['estado'] === 'habilitada', 'banca começa habilitada');
mudarCatalogo($feirante, 'bancaEstado', ['id' => $bancaE04, 'estado' => 'habilitada'], 403);
mudarCatalogo($feirante, 'foto', ['banca' => $bancaE04, 'arquivo' => base64_encode('<?php echo 1;')], 422);
$webpOriginal = file_get_contents(__DIR__ . '/recursos/pera.webp');
$fotoE04 = mudarCatalogo($feirante, 'foto', ['banca' => $bancaE04, 'arquivo' => base64_encode($webpOriginal . 'GPS-TESTE')])['id'];
$previa = base64_decode(contaHttp($feirante, 'fotoVer', ['banca' => $bancaE04, 'id' => $fotoE04])['imagem'], true);
conferir(getimagesizefromstring($previa)[2] === IMAGETYPE_WEBP && !str_contains($previa, 'GPS-TESTE'), 'imagem reprocessada');
mudarCatalogo($feirante, 'bancaPerfil', ['banca' => $bancaE04, 'nome' => 'Banca E04', 'ponto' => 'Portão da feira', 'avatar' => $fotoE04]);
$agoraBanca = new DateTimeImmutable('now', new DateTimeZone('America/Sao_Paulo'));
$termosE04 = ['banca' => $bancaE04, 'produto' => $produtoE04, 'conteudo' => 1000, 'saldo' => 2,
    'preco' => '23,05', 'compraDireta' => '1', 'minimo' => 1, 'variedade' => 'Açaí', 'embalagem' => 'Caixa', 'acucar' => 'sem',
    'inicio' => $agoraBanca->modify('+2 days')->format('Y-m-d\TH:i'),
    'fim' => $agoraBanca->modify('+2 days +2 hours')->format('Y-m-d\TH:i'),
    'limite' => $agoraBanca->modify('+1 day')->format('Y-m-d\TH:i'),
    'ponto' => 'Portão da feira', 'modalidade' => 'entrega_a_combinar', 'recado' => 'Sem açúcar.',
    'capa' => $fotoE04, 'chaveEnvio' => chaveCatalogo()];
mudarCatalogo($feirante, 'ofertaNova', ['acucar' => 'nao_aplicavel', 'chaveEnvio' => chaveCatalogo()] + $termosE04, 422);
$novaE04 = mudarCatalogo($feirante, 'ofertaNova', $termosE04);
conferir(mudarCatalogo($feirante, 'ofertaNova', $termosE04) === $novaE04, 'repetição preserva lote');
mudarCatalogo($feirante, 'ofertaNova', ['preco' => '20'] + $termosE04, 409);
$publicar = ['banca' => $bancaE04, 'oferta' => $novaE04['id'], 'revisao' => 1];
mudarCatalogo($m, 'bancaEstado', ['id' => $bancaE04, 'estado' => 'suspensa']);
mudarCatalogo($feirante, 'ofertaPublicar', $publicar, 422);
fotoCatalogo('capa', $novaE04['id'], 404);
mudarCatalogo($m, 'bancaEstado', ['id' => $bancaE04, 'estado' => 'habilitada']);
mudarCatalogo($feirante, 'ofertaPublicar', $publicar);
conferir(str_contains(paginaFeira('?q=E04'), 'R$ 23,05'), 'oferta publicada');
fotoCatalogo('capa', $novaE04['id'], 200);
fotoCatalogo('avatar', $bancaE04, 200);
mudarCatalogo($feirante, 'fotoExcluir', ['id' => $fotoE04, 'banca' => $bancaE04], 409);
$mudarBanca = fn($id) => ['banca' => $id, 'espaco' => 'vendedor'];
$estranho = [];
contaHttp($estranho, 'estado');
contaHttp($estranho, 'entrar', $login);
contaHttp($estranho, 'perfil', $mudarBanca($bancaE04), 403);
mudarCatalogo($estranho, 'ofertaPausar', $publicar, 403);
mudarCatalogo($estranho, 'estoque', ['banca' => $bancaE04, 'lote' => $novaE04['lote']], 403);
contaHttp($estranho, 'sair');
$direta = $pdo->prepare('SELECT COUNT(*) FROM agb_venda_direta WHERE oferta=UNHEX(?) AND revisao=1');
$direta->execute([$novaE04['id']]);
conferir($direta->fetchColumn() === 1, 'titular habilita compra direta na revisão');
$repetir = ['lote' => $novaE04['lote'], 'preco' => '31', 'chaveEnvio' => chaveCatalogo()] + $termosE04;
$irmaE04 = mudarCatalogo($feirante, 'ofertaNova', $repetir);
conferir($irmaE04['lote'] === $novaE04['lote'], 'duas ofertas do lote');
mudarCatalogo($feirante, 'ofertaPublicar', ['oferta' => $irmaE04['id']] + $publicar);
$perda = ['banca' => $bancaE04, 'lote' => $novaE04['lote'], 'saldoAtual' => 2, 'tipo' => 'perda',
    'quantidade' => 2, 'motivo' => 'Perda no ensaio', 'chaveEnvio' => chaveCatalogo()];
conferir(mudarCatalogo($feirante, 'estoque', $perda)['saldo'] === 0, 'saldo compartilhado');
conferir(mudarCatalogo($feirante, 'estoque', $perda)['saldo'] === 0, 'movimento idempotente');
mudarCatalogo($feirante, 'estoque', ['chaveEnvio' => chaveCatalogo()] + $perda, 409);
mudarCatalogo($feirante, 'estoque', ['chaveEnvio' => chaveCatalogo(), 'saldoAtual' => 0] + $perda, 422);
fotoCatalogo('capa', $novaE04['id'], 404);
fotoCatalogo('capa', $irmaE04['id'], 404);
mudarCatalogo($feirante, 'estoque', ['chaveEnvio' => chaveCatalogo(), 'tipo' => 'entrada', 'saldoAtual' => 0] + $perda);
mudarCatalogo($feirante, 'ofertaPausar', $publicar);
fotoCatalogo('capa', $novaE04['id'], 404);
mudarCatalogo($feirante, 'ofertaRevisar', ['chaveEnvio' => chaveCatalogo(), 'capa' => '', 'preco' => '24'] + $publicar + $termosE04);
mudarCatalogo($feirante, 'ofertaPublicar', $publicar, 409);
mudarCatalogo($feirante, 'ofertaPublicar', ['revisao' => 2] + $publicar, 422);
$pdo->prepare('UPDATE agb_oferta_revisao SET inicio_utc=UTC_TIMESTAMP()-INTERVAL 2 DAY, fim_utc=UTC_TIMESTAMP()-INTERVAL 1 DAY
    WHERE oferta_id=UNHEX(?)')->execute([$irmaE04['id']]);
fotoCatalogo('capa', $irmaE04['id'], 404);
mudarCatalogo($m, 'regiaoEstado', ['id' => $regiaoE04, 'ativa' => 0]);
fotoCatalogo('avatar', $bancaE04, 404);
mudarCatalogo($m, 'regiaoEstado', ['id' => $regiaoE04, 'ativa' => 1]);
mudarCatalogo($m, 'bancaEstado', ['id' => $bancaE04, 'estado' => 'suspensa']);
fotoCatalogo('avatar', $bancaE04, 404);
conferir(count(contaHttp($feirante, 'bancaPainel', $perfilE04)['ofertas']) === 2, 'suspensão mantém histórico');
$pdo->prepare('UPDATE agb_chave SET revogada=UTC_TIMESTAMP() WHERE id=?')->execute([$chaveModeracao]);
mudarCatalogo($m, 'regiao', ['nome' => 'Revogado'], 403);
$pdo->beginTransaction();
$trava = $pdo->prepare('SELECT saldo FROM agb_estoque WHERE lote=UNHEX(?) FOR UPDATE');
$trava->execute([$novaE04['lote']]);
$contasDb->exec('SET SESSION innodb_lock_wait_timeout=1');
$disputa = $contasDb->prepare('UPDATE agb_estoque SET saldo=saldo+1 WHERE lote=UNHEX(?)');
try {
    $disputa->execute([$novaE04['lote']]);
    conferir(false, 'estoque bloqueado pela primeira conexão');
} catch (PDOException $erro) {
    conferir($erro->errorInfo[1] === 1205, 'disputa pela mesma linha de lote');
} finally {
    $pdo->rollBack();
}
contaHttp($feirante, 'sair');
echo "OK · E04 · aprovação, catálogo, isolamento, rascunho, publicação, fotos, saldo compartilhado, expiração e versões.\n";
