<?php
declare(strict_types=1);

$pdo->exec('USE ensaio_restaurado');
configEnsaio('Contas', ['banco'=>'ensaio_restaurado'] + $cfgConta);
configEnsaio('Feira', ['banco'=>'ensaio_restaurado','dominio'=>$cfgConta['dominio']] + $leitura);
try {
    abrirE06('index.php');
    driver("$sessao/cookie", null, 'DELETE');
    abrirE06('index.php');
    conferir(js("return document.querySelectorAll('.produto article').length === 6"), 'feira restaurada da apresentação');
    abrirE06('conta.php?seguranca=1');
    aguardar(fn() => js("return !!document.querySelector('[name=email]')"), 'conta administrativa fictícia');
    cdpConta('WebAuthn.enable', []);
    $chaveDemo = cdpConta('WebAuthn.addVirtualAuthenticator', ['options'=>$opcoesVirtual])['authenticatorId'];
    try {
        passoConta("await salvar('entrar', arguments[0], '')", [$credenciais['auditoria-demo']]);
        $provaDemo = ['senha'=>$credenciais['auditoria-demo']['senha'],'apelido'=>'Chave do ensaio'];
        passoConta("await chave('registrar', arguments[0])", [$provaDemo]);
        importar('operador-demo');
        conferir($pdo->query('SELECT @autorizacoes_demo')->fetchColumn() === 1, 'papel de auditoria da apresentação');
        passoConta("await chave('administrar', arguments[0])", [$provaDemo]);
        passoConta("await api('auditoria')");
        $idPedidoDemo = $pdo->query("SELECT HEX(pedido) FROM agb_andamento_pedido WHERE fase='concluido' LIMIT 1")->fetchColumn();
        passoConta("const r=await api('pedidoAuditar',{id:arguments[0]});
            if(r.transicoes.length!==5) throw Error('Histórico da demonstração incompleto')", [$idPedidoDemo]);
    } finally {
        cdpConta('WebAuthn.removeVirtualAuthenticator', ['authenticatorId'=>$chaveDemo]);
        cdpConta('WebAuthn.disable', []);
    }
    echo "OK · apresentação Chromium · carga restaurada e auditoria de uma venda por senha e chave.\n";
} finally {
    configEnsaio('Feira', $leitura);
    configEnsaio('Contas', $cfgConta);
    $pdo->exec('USE ensaio');
}
