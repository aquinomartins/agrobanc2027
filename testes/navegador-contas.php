<?php
declare(strict_types=1);

function cdpConta(string $cmd, array $params): mixed
{
    global $sessao;
    return driver("$sessao/goog/cdp/execute", ['cmd' => $cmd, 'params' => (object)$params]);
}

function passoConta(string $script, array $argumentos = [], string $esperado = 'ok'): void
{
    global $sessao;
    $r = driver("$sessao/execute/async", [
        'script' => "const pronto = arguments[arguments.length - 1]; (async () => { $script })()
            .then(() => pronto('ok'), e => pronto(e.codigo || e.name));",
        'args' => $argumentos,
    ]);
    conferir($r === $esperado, 'passo de conta ' . substr($script, 0, 24) . " esperado $esperado, recebeu $r");
}

$paginaConta = "$lab/publico/feira/conta.php";
$htmlConta = file_get_contents($paginaConta);
$paginaLegada = str_replace([
    '<script defer src="rede.js?v=1"></script>',
    '<a id="repetir-conta" href="">Tentar novamente</a>',
], '', $htmlConta, $ajustesConta);
conferir($ajustesConta === 2, 'reproduzir página de conta anterior');
file_put_contents($paginaConta, $paginaLegada);
cdpConta('Network.enable', []);
cdpConta('Network.setBlockedURLs', ['urls'=>['*rede.js*']]);
try {
    driver("$sessao/url", ['url' => "$origemConta/feira/conta.php"]);
    aguardar(fn() => js("return document.querySelector('#aviso').textContent.includes('Falha ao carregar') &&
        !document.querySelector('#repetir-conta').hidden && document.querySelector('#conteudo').ariaBusy==='false'"),
        'página anterior sai da espera e mostra a falha de carregamento');
    cdpConta('Network.setBlockedURLs', ['urls'=>[]]);
    clicarFeira('#repetir-conta');
    aguardar(fn() => js("return !!document.querySelector('input[name=email]')"),
        'página anterior carrega o formulário depois de repetir');
} finally {
    cdpConta('Network.setBlockedURLs', ['urls'=>[]]);
    cdpConta('Network.disable', []);
    file_put_contents($paginaConta, $htmlConta);
}
echo "OK · Conta Chromium · página anterior e recuperação após bloqueio do script de rede.\n";

$redeLenta = cdpConta('Page.addScriptToEvaluateOnNewDocument', ['source'=> <<<'JS'
    const temporizador = window.setTimeout.bind(window);
    window.setTimeout = (acao, prazo, ...args) => temporizador(acao, prazo===12000 ? 100 : prazo, ...args);
    const enviar = window.fetch.bind(window);
    window.fetch = (url, opcoes) => url==='acesso.php' ? new Promise((resolve,reject) => {
        opcoes.signal.addEventListener('abort', () => {
            window.fetch=enviar;
            window.setTimeout=temporizador;
            reject(new DOMException('timeout','AbortError'));
        }, {once:true});
    }) : enviar(url,opcoes);
    JS])['identifier'];
driver("$sessao/url", ['url' => "$origemConta/feira/conta.php"]);
cdpConta('Page.removeScriptToEvaluateOnNewDocument', ['identifier'=>$redeLenta]);
aguardar(fn() => js("return !document.querySelector('#repetir-conta').hidden &&
    document.querySelector('#aviso').textContent.includes('demorou') && document.querySelector('#conteudo').ariaBusy==='false'"),
    'conta interrompe a espera e oferece nova tentativa');
clicarFeira('#repetir-conta');
aguardar(fn() => js("return document.querySelector('input[name=email]') !== null"), 'entrada pronta');
conferir(js("return isSecureContext && !!window.PublicKeyCredential"), 'contexto seguro WebAuthn');
cdpConta('WebAuthn.enable', []);
$opcoesVirtual = ['protocol' => 'ctap2', 'transport' => 'internal', 'hasResidentKey' => true,
    'hasUserVerification' => true, 'isUserVerified' => true, 'automaticPresenceSimulation' => true];
$virtual = cdpConta('WebAuthn.addVirtualAuthenticator', ['options' => $opcoesVirtual])['authenticatorId'];
js("document.querySelector('[name=email]').value=arguments[0];document.querySelector('[name=senha]').value=arguments[1];
    document.querySelector('form').requestSubmit()", [$email, $login['senha']]);
aguardar(fn() => js("return document.querySelector('#conteudo h1').textContent===arguments[0]", [$cad['nome']]), 'login por senha');
$senhaProva = ['senha' => $login['senha'], 'apelido' => 'Chave de teste'];
passoConta("await api('opcoes', {uso:'registrar',nome:'teste',senha:'invalida'})", [], 'credenciais');
passoConta("await chave('registrar', arguments[0])", [$senhaProva]);
$primeira = $pdo->query('SELECT id FROM agb_chave WHERE conta=' . $pdo->quote($uid))->fetchColumn();
conferir(is_string($primeira), 'primeira chave');
passoConta("await salvar('sair', {}, '')");
passoConta("await chave('entrar')");
conferir(js("return conta.email===arguments[0]", [$email]), 'chave vinculada à conta');
passoConta("await salvar('sair', {}, '')");
$provaJs = <<<'JS'
const {opcoes} = await api('opcoes', {uso: 'entrar'});
opcoes.challenge = decodificar(opcoes.challenge);
const c = await navigator.credentials.get({publicKey: opcoes});
const r = c.response;
window.provaLocal = {uso:'entrar', cliente:codificar(r.clientDataJSON), credencial:codificar(c.rawId),
    titular:codificar(r.userHandle), autenticador:codificar(r.authenticatorData), assinatura:codificar(r.signature)};
JS;
cdpConta('WebAuthn.setResponseOverrideBits', ['authenticatorId' => $virtual, 'isBadUV' => true]);
passoConta($provaJs . "await api('provar', provaLocal)", [], 'chave');
cdpConta('WebAuthn.setResponseOverrideBits', ['authenticatorId' => $virtual, 'isBadUV' => false]);
passoConta($provaJs . "await api('provar', {...provaLocal, assinatura:'AAAA'})", [], 'chave');
passoConta("await api('provar', provaLocal)", [], 'chave');
passoConta($provaJs . "const json = JSON.parse(new TextDecoder().decode(decodificar(provaLocal.cliente)));
    json.origin='https://outra.invalid'; provaLocal.cliente=codificar(new TextEncoder().encode(JSON.stringify(json)));
    await api('provar', provaLocal)", [], 'chave');
passoConta($provaJs . "await api('provar', {...provaLocal, titular:'AAAA'})", [], 'chave');
passoConta("await chave('entrar')");
$concessao = file_get_contents('banco/operacao/autorizar_operador.sql');
$protocolo = bin2hex(random_bytes(12));
file_put_contents("$lab/banco/operador.sql", str_replace(
    '@conta = NULL, @chave = NULL, @papel = NULL, @protocolo = NULL',
    "@conta = '$uid', @chave = '$primeira', @papel = 'auditoria', @protocolo = '$protocolo'", $concessao));
importar('operador');
conferir($pdo->query("SELECT COUNT(*) FROM agb_evento_acesso WHERE requisicao='$protocolo'")->fetchColumn() === 1, 'concessão auditada');
passoConta("await api('auditoria')", [], 'negado');
passoConta("await api('comparacaoAuditar', {id:arguments[0]})", [$parAuditavel], 'negado');
passoConta("await chave('administrar', arguments[0])", [$senhaProva]);
passoConta("await api('auditoria')");
passoConta("await api('mensagens', arguments[0])", [$canalAuditoria], 'conversaIndisponivel');
passoConta("const r=await api('pedidoAuditar',{id:arguments[0]});
    if(r.aceite.contexto.tipo!=='D09'||r.origem!=='comparacao'||r.incentivo.valores.beneficio!==0||r.transicoes.length!==5||r.transicoes[4].decisao.valores.fase!=='concluido')throw Error('reprodução do pedido')", [$pedidoAuditoria['pedido']]);
passoConta("const r = await api('comparacaoAuditar', {id:arguments[0]});
    if (r.id !== arguments[0] || r.reproducao.ordem.length !== 2 || r.exposicoes.length !== 1 ||
        'sessao' in r || 'semente' in r || 'memoria' in r) throw Error('auditoria sem dados de sessão')", [$parAuditavel]);

passoConta("const d=await api('pedidoIndicadores',{inicio:arguments[0],fim:arguments[0]});
    if(d.resultado.atendidos!==1 || d.resultado.cumpridos!==1 || d.resultado.participacao!==null) throw Error('D11 compra observada')", [$dataIndicadorE073]);

configEnsaio('Contas',$cfgConta+['mecanismos_homologacao'=>true]);
cdpConta('Emulation.setDeviceMetricsOverride',['width'=>390,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
js("document.querySelector('a[href=\"mecanismos.php\"]').click()");
aguardar(fn()=>js("return document.querySelector('#gestao-mecanismos')?.textContent.includes('Pacote vigente')"),
    'auditoria abre o painel de mecanismos em largura móvel');
js("Array.from(document.querySelectorAll('button')).find(b=>b.textContent==='Simular pacote vigente').click()");
aguardar(fn()=>js("return document.querySelector('#gestao-mecanismos').textContent.includes('Benefício fictício')"),
    'exibe resultado D05 e D08 na homologação');
conferir(js("return document.documentElement.scrollWidth<=innerWidth && !document.querySelector('#gestao-mecanismos form')"),
    'painel de auditoria móvel sem controles de alteração');
configEnsaio('Contas',$cfgConta);
driver("$sessao/url", ['url' => "$origemConta/feira/conta.php"]);
aguardar(fn()=>js("return !!document.querySelector('a[href=\"avisos.php?resultados=1\"]')"),'retorno à auditoria após consultar mecanismos');

cdpConta('Emulation.setDeviceMetricsOverride',['width'=>390,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
js("document.querySelector('a[href=\"avisos.php?resultados=1\"]').click()");
aguardar(fn()=>js("return !!document.querySelector('#acompanhamento form')"),'painel de resultados da operação pela auditoria');
js("const f=document.querySelector('#acompanhamento form');f.elements.inicio.value=arguments[0];
    f.elements.fim.value=arguments[0];
    for(const [k,v] of Object.entries({hospedagem:'90',arquivos:'0',avisos:'10',suporte:'20',teto:'100'})) f.elements[k].value=v;
    f.requestSubmit()",[$dataIndicadorE073]);
aguardar(fn()=>js("return document.querySelector('#acompanhamento').textContent.includes('Abastecimento por região e produto')"),
    'auditoria consulta os resultados do período');
conferir(js("const painel=document.querySelector('#acompanhamento').textContent;
    return painel.includes('Custo por compra cumprida') && painel.includes('120,00') && painel.includes('Gastos acima do teto') &&
        document.documentElement.scrollWidth<=innerWidth"),'custo, alerta de teto e painel sem rolagem horizontal em 390 px');
cdpConta('Emulation.setDeviceMetricsOverride',['width'=>1366,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>false]);
driver("$sessao/url", ['url' => "$origemConta/feira/conta.php"]);
aguardar(fn()=>js("return !!document.querySelector('a[href=\"avisos.php?resultados=1\"]')"),'retorno à auditoria elevada');

passoConta("await api('operadores')", [], 'negado');
$novoProtocolo = bin2hex(random_bytes(12));
file_put_contents("$lab/banco/operador.sql", str_replace($protocolo, $novoProtocolo,
    file_get_contents("$lab/banco/operador.sql")));
importar('operador');
conferir($pdo->query("SELECT COUNT(*) FROM agb_evento_acesso WHERE requisicao='$novoProtocolo'")->fetchColumn() === 1, 'renovação auditada');
passoConta("await api('auditoria')", [], 'negado');
$pdo->exec("UPDATE agb_operador SET papel='privacidade' WHERE conta='$uid'");
passoConta("await api('auditoria')", [], 'negado');
passoConta("await chave('administrar', arguments[0])", [$senhaProva]);
passoConta("await api('auditoria')", [], 'negado');
passoConta("await api('responder', arguments[0])", [['id' => $pedidoPrivacidade,
    'justificativa' => 'Identidade conferida', 'resposta' => 'Correção encaminhada.']]);
contaHttp($terceiro, 'entrar', $outraConta);
conferir(contaHttp($terceiro, 'estado')['direitos'][0]['resposta'] === 'Correção encaminhada.', 'resposta ao titular');
$pdo->exec("UPDATE agb_operador SET papel='suporte' WHERE conta='$uid'");
passoConta("await chave('administrar', arguments[0])", [$senhaProva]);
js("Array.from(document.links).find(a=>a.textContent==='Fila de protocolos').click()");
aguardar(fn()=>js("return !!document.querySelector('#suporte ul a')"), 'fila de suporte no navegador');
js("Array.from(document.querySelectorAll('#suporte ul a')).find(a=>a.href.includes(arguments[0])).click()",[$casoNavegador['id']]);
aguardar(fn()=>js("return document.querySelector('#suporte button')?.textContent==='Assumir protocolo'"),'protocolo sem observações antes de atribuição');
js("document.querySelector('#suporte form').requestSubmit()");
aguardar(fn()=>js("return document.querySelector('#suporte ol')?.textContent.includes('Atendimento atribuído')"),'protocolo atribuído');
driver("$sessao/url", ['url'=>"$origemConta/feira/conta.php"]);
aguardar(fn()=>js("return !!document.querySelector('a[href*=gestao]')"),'volta do suporte à conta');
echo "OK · E08.1 Chromium · suporte elevado, fila e atribuição do protocolo.\n";
$pdo->prepare('UPDATE agb_operador SET revogado=UTC_TIMESTAMP() WHERE conta=?')->execute([$uid]);
passoConta("await api('solicitacoes')", [], 'negado');
passoConta("await api('auditoria')", [], 'negado');
passoConta("await atualizar()");
conferir(js("return conta.espaco==='comprador' && !conta.operador"), 'revogação de acesso administrativo');
cdpConta('WebAuthn.removeVirtualAuthenticator', ['authenticatorId' => $virtual]);
$segundo = cdpConta('WebAuthn.addVirtualAuthenticator', ['options' => $opcoesVirtual])['authenticatorId'];
passoConta("await chave('registrar', arguments[0])", [$senhaProva]);
conferir(js("return conta.chaves.length===2"), 'chave adicional');
passoConta("await salvar('remover', arguments[0])", [['id' => $primeira, 'senha' => $login['senha']]]);
conferir(js("return conta.chaves.length===1"), 'remoção de chave');
foreach ([320, 390, 1366] as $largura) {
    cdpConta('Emulation.setDeviceMetricsOverride', ['width' => $largura, 'height' => 840, 'deviceScaleFactor' => 1, 'mobile' => $largura < 700]);
    conferir(js("document.querySelectorAll('details').forEach(e=>e.open=true);
        return document.documentElement.scrollWidth <= innerWidth"), "largura conta $largura");
}
passoConta("await salvar('sair', {}, '')");
contaHttp($dois, 'recuperar', compact('email'));
contaHttp($dois, 'redefinir', ['codigo' => codigoCaixa(), 'senha' => bin2hex(random_bytes(20))]);
passoConta($provaJs . "await api('provar', provaLocal)", [], 'chave');
$chavesRecuperacao = $pdo->prepare('SELECT COUNT(*) FROM agb_chave WHERE conta=? AND revogada IS NULL');
$chavesRecuperacao->execute([$uid]);
conferir($chavesRecuperacao->fetchColumn() === 0, 'recuperação revoga chaves da conta');
cdpConta('WebAuthn.removeVirtualAuthenticator', ['authenticatorId' => $segundo]);
cdpConta('WebAuthn.disable', []);
echo "OK · WebAuthn virtual · duas chaves, login, origem, titular, assinatura, repetição, segundo fator e revogações.\n";
