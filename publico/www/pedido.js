'use strict';

const $ = seletor => document.querySelector(seletor);
const busca = new URLSearchParams(location.search);
const id = busca.get('intencao');
const banca = busca.get('banca');
const formulario = $('#confirmar-pedido');
const estado = $('#estado-atendimento');
const verificar = $('#verificar-pedido');
const entrar = $('#entrar-pedido');
let csrf = '';
let resumo;
let pagina;
const estadoErro = {
    ausente:'Pedido indisponível para esta conta.',
    negado:'Seu perfil não tem acesso a estes pedidos.',
    campos:'Confira a referência do pedido.',
    alterado:'A oferta mudou. Volte à loja e revise os termos atuais.',
    intencaoExpirada:'O prazo da revisão terminou. Volte à loja para uma nova cotação.',
    saldoCotacao:'A quantidade ficou indisponível. Volte à loja para revisar a oferta.',
    chaveUsada:'Os dados da confirmação divergiram. Verifique o pedido antes de confirmar.',
    sessao:'Entre na sua conta para continuar.',
    csrf:'Sua sessão mudou. Entre novamente para continuar.',
    limite:'Aguarde alguns minutos antes de consultar novamente.'
};

function link(texto, href) {
    const a = document.createElement('a');
    a.href = href;
    a.textContent = texto;
    return a;
}

async function api(acao, dados = {}) {
    const resposta = await fetch(acao ? 'acesso.php' : 'acesso.php?atendimento=1', acao ? {
        method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...dados}), signal:AbortSignal.timeout(12000)
    } : {cache:'no-store', signal:AbortSignal.timeout(12000)});
    const json = await resposta.json();
    csrf = json.csrf || csrf;
    if (!resposta.ok) {
        const erro = new Error(json.erro);
        erro.cotacao = json.dados?.cotacao;
        throw erro;
    }
    return json.dados;
}

function informar(erro) {
    estado.textContent = estadoErro[erro.message] || 'Não foi possível verificar. Consulte o pedido novamente.';
    if (['sessao','csrf','ausente','negado'].includes(erro.message)) {
        $('#termos').replaceChildren();
        formulario.hidden = true;
        entrar.hidden = !['sessao','csrf'].includes(erro.message);
        verificar.hidden = true;
    }
}

function pintar(dados) {
    const t = dados.termos;
    resumo = dados.resumo;
    verificar.hidden = true;
    const revisao = !dados.pedido && !banca;
    const vencida = revisao && Date.now() >= dados.validade * 1000;
    formulario.hidden = !revisao || vencida;
    $('#titulo-pedido').textContent = dados.pedido ? 'Pedido confirmado' : 'Revise seu pedido';
    estado.textContent = dados.pedido ? 'Pedido ' + dados.pedido + ' · Retirada agendada na janela da oferta.'
        : vencida ? estadoErro.intencaoExpirada : 'Confira o valor e a retirada antes de confirmar.';
    apresentarTermos($('#termos'), {...t, validade:revisao ? dados.validade : null});
    const parametros = new URLSearchParams({id:t.banca, oferta:t.id});
    if (t.comparacao) parametros.set('par',t.comparacao);
    const loja = 'loja.php?' + parametros + '#oferta-' + t.id;
    $('#voltar-atendimento').replaceChildren(link(revisao ? 'Voltar à loja e ajustar' : 'Ver anúncio',loja),
        link(banca ? 'Pedidos da banca' : 'Meus pedidos',banca ? 'pedido.php?banca=' + encodeURIComponent(banca) : 'pedido.php'));
}

async function consultar() {
    const dados = await api('pedidoConsultar', {id,...(banca ? {banca} : {})});
    pintar(dados);
}

async function listar() {
    const dados = await api('pedidosListar', {...(banca ? {banca} : {}), ...(pagina ? {antes:pagina} : {})});
    const lista = $('#lista-conversas');
    for (const item of dados.pedidos) {
        const li = document.createElement('li');
        const p = new URLSearchParams({intencao:item.intencao});
        if (banca) p.set('banca',banca);
        li.append(link(item.termos.nome + ' · ' + item.termos.vendedor + ' · ' + item.pedido,'pedido.php?' + p));
        lista.append(li);
    }
    pagina = dados.antes;
    $('#mais-pedidos').hidden = !pagina;
    estado.textContent = lista.children.length ? '' : 'Nenhum pedido confirmado.';
}

entrar.addEventListener('click', () => sessionStorage.setItem('agrobanc-retorno',location.href));
verificar.addEventListener('click', async () => {
    verificar.disabled = true;
    try { await consultar(); } catch (erro) { informar(erro); } finally { verificar.disabled = false; }
});
formulario.addEventListener('submit', async e => {
    e.preventDefault();
    const botao = formulario.querySelector('button');
    if (botao.disabled || formulario.hidden) return;
    botao.disabled = true;
    estado.textContent = 'Verificando pedido…';
    try {
        pintar(await api('pedidoConfirmar',{id,resumo}));
    } catch (erro) {
        formulario.hidden = true;
        if (estadoErro[erro.message]) {
            informar(erro);
            if (erro.cotacao) {
                $('#titulo-pedido').textContent = 'Termos atualizados';
                apresentarTermos($('#termos'),erro.cotacao);
            }
            verificar.hidden = erro.message !== 'chaveUsada';
        } else {
            verificar.hidden = false;
            try {
                const dados = await api('pedidoConsultar',{id});
                pintar(dados);
                if (!dados.pedido) estado.textContent = 'Confirmação ainda pendente. Confira os termos antes de tentar novamente.';
            } catch {
                estado.textContent = 'Verificando pedido. Consulte o resultado antes de confirmar novamente.';
            }
        }
    } finally { botao.disabled = false; }
});
$('#mais-pedidos').addEventListener('click', async e => {
    const botao = e.currentTarget;
    botao.disabled = true;
    try { await listar(); } catch (erro) { informar(erro); } finally { botao.disabled = false; }
});
window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
(async () => {
    try {
        const sessao = await api();
        if (!sessao.autenticada) throw new Error('sessao');
        if (id) await consultar();
        else {
            $('#titulo-pedido').textContent = banca ? 'Pedidos da banca' : 'Meus pedidos';
            await listar();
        }
    } catch (erro) {
        informar(erro);
        if (id && !estadoErro[erro.message]) verificar.hidden = false;
    }
})();
