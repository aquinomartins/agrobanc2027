<?php
declare(strict_types=1);

// Continuação da mesma venda criada pelo navegador em navegador-pedidos.php.
function acionarRetiradaNavegador(string $acao, string $titulo, bool $dialogo = false): void
{
    global $sessao;
    if ($dialogo) {
        // Aciona pelo próximo ciclo de eventos para que o WebDriver possa aceitar o diálogo.
        js("const botao=document.querySelector('[data-operacao=\"'+arguments[0]+'\"]');setTimeout(()=>botao.click(),10)",[$acao]);
        aguardar(function () use ($sessao): bool {
            try { return is_string(driver("$sessao/alert/text",null,'GET')); } catch (RuntimeException) { return false; }
        },'diálogo da retirada');
        driver("$sessao/alert/accept",(object)[]);
    } else {
        js("document.querySelector('[data-operacao=\"'+arguments[0]+'\"]').click()",[$acao]);
    }
    aguardar(fn()=>js("return document.querySelector('#titulo-pedido').textContent===arguments[0] &&
        document.querySelector('#estado-atendimento').textContent.startsWith('Pedido ')",[$titulo]),"$acao refletida no pedido");
}

acionarRetiradaNavegador('preparar','Em preparo');
acionarRetiradaNavegador('pronto','Pronto para retirada');
acionarRetiradaNavegador('pagamento','Pronto para retirada',true);
conferir(js("return document.querySelector('#pagamento-pedido').textContent.includes('declarou') &&
    document.querySelector('#recebimento-pedido').textContent.includes('pendente')"),'pagamento e recebimento separados na tela');
acionarRetiradaNavegador('saida','Saída registrada',true);
driver("$sessao/cookie",null,'DELETE');
abrirE06('conta.php');
aguardar(fn()=>js("return !!document.querySelector('[name=email]')"),'volta do comprador');
passoConta("await salvar('entrar', arguments[0], '')",[$loginE06]);
abrirE06('pedido.php?intencao='.$intencaoNavegador);
aguardar(fn()=>js("return !!document.querySelector('[data-operacao=receber]')"),'comprador pode confirmar o recebimento');
acionarRetiradaNavegador('receber','Compra concluída',true);
conferir(js("return document.querySelectorAll('#historico-pedido li').length===6 &&
    document.querySelector('#recebimento-pedido').textContent.includes('confirmou')"),'histórico da compra cumprida');

$buscaE073 = 'index.php?q=pera&preferencia=sabado';
abrirE06($buscaE073);
$grupoNavegador = js("const s=document.querySelector('[data-par]');
    s.querySelector('[data-ver-oferta]').scrollIntoView({block:'center'});
    const topo=s.getBoundingClientRect().top, id=s.dataset.par;
    s.querySelector('[data-ver-oferta]').click();return {id,topo}");
aguardar(fn()=>js("return Boolean(document.querySelector('.loja-oferta:target'))"),'loja a partir da feira filtrada');
js("document.querySelector('[data-retomar-feira]').click()");
aguardar(fn()=>js("return document.querySelector('[name=q]')?.value==='pera' &&
    document.querySelector('[data-par]')?.dataset.par===arguments[0]",[$grupoNavegador['id']]),'mesmo par e filtros na retomada');
aguardar(fn()=>js("return Math.abs(document.querySelector('[data-par]').getBoundingClientRect().top-arguments[0])<5",[$grupoNavegador['topo']]),
    'posição da comparação recuperada');
js("document.querySelector('[data-ver-oferta]').click()");
aguardar(fn()=>js("return Boolean(document.querySelector('.loja-oferta:target'))"),'segunda ida à loja');
$precoE073 = $pdo->prepare('UPDATE agb_oferta_revisao SET preco_centavos=? WHERE oferta_id=UNHEX(?)');
$precoE073->execute([2350,$peraE072]);
try {
    js("document.querySelector('[data-retomar-feira]').click()");
    aguardar(fn()=>js("return document.querySelector('#estado-feira')?.textContent.includes('O preço mudou') && location.search.includes('q=pera')"),
        'aviso de preço atualizado na retomada');
} finally {
    $precoE073->execute([2300,$peraE072]);
}
echo "OK · E07.3 Chromium · venda da banca e do comprador, histórico e retorno à feira com a posição, o par e os filtros.\n";
