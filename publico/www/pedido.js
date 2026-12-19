'use strict';

const $ = seletor => document.querySelector(seletor);
const busca = new URLSearchParams(location.search);
const id = busca.get('intencao');
const banca = busca.get('banca');
const formulario = $('#confirmar-pedido');
const estado = $('#estado-atendimento');
const verificar = $('#verificar-pedido');
const entrar = $('#entrar-pedido');
const retirada = $('#retirada-pedido');
const acoesRetirada = $('#acoes-retirada');
const lista = $('#lista-conversas');
const mais = $('#mais-pedidos');
const recarregar = $('#recarregar-pedidos') || link('Tentar novamente','');
if (!recarregar.isConnected) {
    recarregar.id = 'recarregar-pedidos';
    estado.after(recarregar);
}
let abrindo = false;
let operacaoPendente;
const fases = {confirmado:'Pedido confirmado', preparo:'Em preparo', pronto:'Pronto para retirada',
    entregue:'Saída registrada', concluido:'Compra concluída', cancelado:'Pedido cancelado'};
const acoes = {preparar:'Iniciar preparo', pronto:'Marcar como pronto', saida:'Registrar saída física',
    pagamento:'Declarar pagamento recebido', receber:'Confirmar recebimento da mercadoria', cancelar:'Cancelar pedido'};
const historico = {preparar:'Preparo iniciado', pronto:'Pronto para retirada', saida:'Saída física registrada',
    pagamento:'Pagamento declarado', receber:'Recebimento confirmado', cancelar:'Pedido cancelado', estorno_integral:'Estorno integral'};
const dataHora = new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'});
const moeda = new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
let csrf = '';
let resumo;
let pagina;
const estadoErro = {
    arquivosPedidos:'Falha ao carregar os arquivos de pedidos. Tente novamente.',
    ausente:'Pedido indisponível para esta conta.',
    negado:'Seu perfil não tem acesso a estes pedidos.',
    campos:'Confira a referência do pedido.',
    alterado:'A oferta mudou. Volte à loja e revise os termos atuais.',
    intencaoExpirada:'O prazo da revisão terminou. Volte à loja para uma nova cotação.',
    saldoCotacao:'A quantidade ficou indisponível. Volte à loja para revisar a oferta.',
    pedidoAlterado:'O pedido mudou. Confira a situação atual antes de tentar novamente.',
    transicaoIndisponivel:'Esta ação está indisponível para a situação atual do pedido.',
    loteBloqueado:'A banca está conferindo o estoque deste lote. A retirada está pendente.',
    estoqueInconsistente:'O estoque precisa ser conferido pela banca.',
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
    const {resposta, json} = await jsonAgrobanc(acao ? 'acesso.php' : 'acesso.php?atendimento=1', acao ? {
        method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...dados})
    } : {cache:'no-store'});
    csrf = json?.csrf || csrf;
    if (!resposta.ok || !json?.dados) {
        const erro = erroAgrobanc(resposta,json);
        erro.cotacao = json?.dados?.cotacao;
        throw erro;
    }
    return json.dados;
}

function informar(erro) {
    estado.textContent = estadoErro[erro.message] || (typeof avisoRedeAgrobanc === 'function' && avisoRedeAgrobanc(erro))
        || 'Não foi possível consultar os pedidos. Tente novamente.';
    if (['sessao','csrf','ausente','negado'].includes(erro.message)) {
        $('#termos').replaceChildren();
        if ($('#titulo-termos')) $('#titulo-termos').hidden = true;
        lista.replaceChildren();
        pagina = undefined;
        mais.hidden = true;
        formulario.hidden = true;
        retirada.hidden = true;
        entrar.hidden = !['sessao','csrf'].includes(erro.message);
        verificar.hidden = true;
    }
}

function carregarArquivo(endereco) {
    return new Promise((resolve,reject) => {
        const script = document.createElement('script');
        script.src = endereco;
        script.onload = resolve;
        script.onerror = () => {
            script.remove();
            reject(new Error('arquivosPedidos'));
        };
        document.head.append(script);
    });
}

function mostrarTermos(dados) {
    apresentarTermos($('#termos'),dados);
    if ($('#titulo-termos')) $('#titulo-termos').hidden = false;
}

function gravarComprovante(dados) {
    const t = dados.termos;
    const data = valor => dataHora.format(new Date(valor*1000));
    const texto = [
        'Agrobanc · Comprovante do pedido', 'Pedido ' + dados.pedido, 'Banca ' + t.vendedor,
        'Produto ' + t.nome, 'Pacotes ' + t.pacotes, 'Valor por pacote ' + moeda.format(t.preco/100), 'Total ' + moeda.format(t.total/100),
        'Retirada de ' + data(t.retirada) + ' a ' + data(t.ate), 'Local ' + t.ponto,
        'Situação ' + fases[dados.fase], $('#pagamento-pedido').textContent,
        $('#recebimento-pedido').textContent, ''
    ].join('\n');
    const url = URL.createObjectURL(new Blob([texto],{type:'text/plain;charset=UTF-8'}));
    const arquivo = link('',url);
    arquivo.download = 'agrobanc-pedido-' + dados.pedido + '.txt';
    arquivo.click();
    setTimeout(()=>URL.revokeObjectURL(url),1000);
}

function pintarRetirada(dados) {
    retirada.hidden = !dados.pedido;
    if (retirada.hidden) return;
    $('#pagamento-pedido').textContent = {
        pendente:'Pagamento pendente de declaração da banca.',
        declarado:'A banca declarou o recebimento do pagamento.',
        estorno_integral:'Pagamento estornado integralmente.'
    }[dados.pagamento];
    $('#recebimento-pedido').textContent = dados.recebido ? 'O comprador confirmou o recebimento da mercadoria.'
        : dados.fase === 'cancelado' ? 'Retirada cancelada.' : 'Recebimento da mercadoria pendente.';
    $('#baixar-pedido').onclick = () => gravarComprovante(dados);
    acoesRetirada.replaceChildren();
    for (const operacao of dados.acoes || []) {
        const botao = document.createElement('button');
        botao.type = 'button';
        botao.textContent = acoes[operacao];
        botao.dataset.operacao = operacao;
        botao.disabled = !!operacaoPendente && operacaoPendente.operacao !== operacao;
        botao.addEventListener('click', () => registrarRetirada(operacao,dados.versao));
        acoesRetirada.append(botao);
    }
    const painelSuporte = $('#suporte-pedido');
    const contexto = new URLSearchParams({pedido:dados.pedido});
    if (banca) contexto.set('banca',banca);
    painelSuporte.replaceChildren(link('Pedir atendimento sobre este pedido','suporte.php?' + contexto));
    for (const caso of dados.casos || []) {
        const parametros = new URLSearchParams({id:caso.id});
        if (banca) parametros.set('banca',banca);
        const p = document.createElement('p');
        p.append(link('Protocolo ' + caso.id + (caso.status === 'resolvido' ? ' · Resolvido' : ' · Em acompanhamento'),
            'suporte.php?' + parametros));
        painelSuporte.append(p);
    }
    const lista = $('#historico-pedido');
    lista.replaceChildren();
    for (const evento of [{operacao:'confirmado',instante:dados.criado,lado:'comprador'},...(dados.historico || [])]) {
        const item = document.createElement('li');
        const data = new Date(evento.instante.replace(' ','T').slice(0,23) + 'Z');
        item.textContent = (historico[evento.operacao] || fases.confirmado) + ' · ' +
            (({banca:'Banca',comprador:'Comprador',suporte:'Suporte'}[evento.lado])) + ' · ' + dataHora.format(data);
        lista.append(item);
    }
}

async function registrarRetirada(operacao,versao) {
    if (operacaoPendente && operacaoPendente.operacao !== operacao) return;
    if (!operacaoPendente) {
        const perguntas = {saida:'A mercadoria saiu da banca?', pagamento:'Você recebeu o valor deste pedido?',
            receber:'Você recebeu a mercadoria deste pedido?', cancelar:'Cancelar o pedido e liberar os pacotes?'};
        if (perguntas[operacao] && !window.confirm(perguntas[operacao])) return;
        operacaoPendente = {id,operacao,versao,chave:chaveAcaoAgrobanc(),...(banca ? {banca} : {})};
    }
    acoesRetirada.querySelectorAll('button').forEach(b => { b.disabled = true; });
    estado.textContent = 'Registrando…';
    try {
        const dados = await api('pedidoTransicao',operacaoPendente);
        operacaoPendente = null;
        pintar(dados);
    } catch (erro) {
        if (estadoErro[erro.message]) {
            operacaoPendente = null;
            if (['pedidoAlterado','transicaoIndisponivel'].includes(erro.message)) {
                try { await consultar(); } catch { verificar.hidden = false; }
            }
            informar(erro);
        } else {
            estado.textContent = 'Verificando pedido. Consulte o resultado antes de repetir a ação.';
            verificar.hidden = false;
        }
    }
}

function pintar(dados) {
    const t = dados.termos;
    resumo = dados.resumo;
    verificar.hidden = true;
    const revisao = !dados.pedido && !banca;
    const vencida = revisao && Date.now() >= dados.validade * 1000;
    formulario.hidden = !revisao || vencida;
    $('#titulo-pedido').textContent = dados.pedido ? (dados.pagamento === 'estorno_integral' ? 'Estorno registrado' : (fases[dados.fase] || fases.confirmado)) : 'Revise seu pedido';
    estado.textContent = dados.pedido ? 'Pedido ' + dados.pedido
        : vencida ? estadoErro.intencaoExpirada : 'Confira o valor e a retirada antes de confirmar.';
    mostrarTermos({...t, validade:revisao ? dados.validade : null});
    const parametros = new URLSearchParams({id:t.banca, oferta:t.id});
    if (t.comparacao) parametros.set('par',t.comparacao);
    const loja = 'loja.php?' + parametros + '#oferta-' + t.id;
    const feira = link('Voltar à feira','index.php');
    feira.dataset.retomarFeira = '';
    $('#voltar-atendimento').replaceChildren(link(revisao ? 'Voltar à loja e ajustar' : 'Ver anúncio',loja),
        link(banca ? 'Pedidos da banca' : 'Meus pedidos',banca ? 'pedido.php?banca=' + encodeURIComponent(banca) : 'pedido.php'),feira);
    if (typeof navegacaoFeira !== 'undefined') navegacaoFeira.adaptar();
    pintarRetirada(dados);
}

async function consultar() {
    const dados = await api('pedidoConsultar', {id,...(banca ? {banca} : {})});
    if (operacaoPendente && dados.versao !== operacaoPendente.versao) operacaoPendente = null;
    pintar(dados);
    if (operacaoPendente) estado.textContent = 'A ação ainda não aparece no histórico. Você pode repeti-la.';
}

async function listar() {
    const dados = await api('pedidosListar', {...(banca ? {banca} : {}), ...(pagina ? {antes:pagina} : {})});
    for (const item of dados.pedidos) {
        const li = document.createElement('li');
        const p = new URLSearchParams({intencao:item.intencao});
        if (banca) p.set('banca',banca);
        const cartao = link('', 'pedido.php?' + p);
        cartao.className = 'cartao-pedido';
        const produto = document.createElement('strong');
        produto.textContent = item.termos.nome;
        const situacao = document.createElement('span');
        situacao.className = 'situacao-pedido';
        situacao.textContent = item.pagamento === 'estorno_integral' ? 'Estorno registrado' : (fases[item.fase] || fases.confirmado);
        const resumo = document.createElement('small');
        const pacotes = item.termos.pacotes;
        resumo.textContent = [banca ? '' : item.termos.vendedor, pacotes + (pacotes === 1 ? ' pacote' : ' pacotes')].filter(Boolean).join(' · ');
        const total = document.createElement('strong');
        total.textContent = item.termos.total === null ? 'A combinar' : moeda.format(item.termos.total/100);
        const data = document.createElement('time');
        const instante = new Date((item.criado || '').replace(' ','T').slice(0,23) + 'Z');
        if (!Number.isNaN(instante.getTime())) {
            data.dateTime = instante.toISOString();
            data.textContent = dataHora.format(instante);
        }
        cartao.append(produto,situacao,resumo,total,data);
        li.append(cartao);
        lista.append(li);
    }
    pagina = dados.antes;
    mais.hidden = !pagina;
    estado.textContent = lista.children.length ? '' : 'Nenhum pedido confirmado.';
}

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
        await consultar();
    } catch (erro) {
        formulario.hidden = true;
        if (estadoErro[erro.message]) {
            informar(erro);
            if (erro.cotacao) {
                $('#titulo-pedido').textContent = 'Termos atualizados';
                mostrarTermos(erro.cotacao);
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
mais.addEventListener('click', async e => {
    const botao = e.currentTarget;
    botao.disabled = true;
    try { await listar(); } catch (erro) { informar(erro); } finally { botao.disabled = false; }
});
async function abrirPedidos() {
    if (abrindo) return;
    abrindo = true;
    recarregar.hidden = true;
    entrar.hidden = true;
    estado.textContent = 'Consultando…';
    try {
        if (typeof jsonAgrobanc !== 'function') await carregarArquivo('rede.js?v=1');
        if (typeof jsonAgrobanc !== 'function' || typeof retornoContaAgrobanc === 'undefined') throw new Error('arquivosPedidos');
        entrar.href = retornoContaAgrobanc.entrada();
        const sessao = await api();
        if (!sessao.autenticada) throw new Error('sessao');
        if (id) {
            if (typeof apresentarTermos !== 'function') await carregarArquivo('termos.js');
            if (typeof apresentarTermos !== 'function') throw new Error('arquivosPedidos');
            await consultar();
        } else {
            $('#titulo-pedido').textContent = banca ? 'Pedidos da banca' : 'Meus pedidos';
            await listar();
        }
    } catch (erro) {
        informar(erro);
        recarregar.hidden = ['sessao','csrf','ausente','negado','campos'].includes(erro.message);
    } finally {
        abrindo = false;
    }
}

recarregar.addEventListener('click', evento => { evento.preventDefault(); abrirPedidos(); });
window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
abrirPedidos();
