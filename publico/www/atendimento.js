'use strict';

const $ = seletor => document.querySelector(seletor);
const consulta = new URLSearchParams(location.search);
const oferta = consulta.get('oferta');
const banca = consulta.get('banca');
const cotando = consulta.has('cotacao');
let id = consulta.get('id');
let csrf = '';
let geracao = 0;
let timer;
let lendo = false;
let iniciada = false;
let intervalo = 12000;
let inicio;
let fim;
let envio;
let pagina;
let cotacaoExibida = false;
const abaConversa = $('#conversa');
const areaMensagens = $('#mensagens');
const formulario = $('#enviar');
const texto = $('#texto');
const formCotacao = $('#calcular');
const estado = $('#estado-atendimento');
const erros = {
    sessao: 'Entre na sua conta para continuar.',
    csrf: 'Sua sessão mudou. Entre novamente para continuar.',
    negado: 'Seu perfil não tem acesso a este atendimento.',
    conversaIndisponivel: 'Conversa indisponível para sua conta.',
    ofertaIndisponivel: 'Esta oferta está indisponível.',
    alterado: 'A oferta mudou. Volte ao anúncio para conferir as condições atuais.',
    quantidadeCotacao: 'Confira o mínimo de pacotes indicado na oferta.',
    saldoCotacao: 'A quantidade solicitada está indisponível. Reduza o número de pacotes.',
    semEntrega: 'Esta oferta permite retirada.',
    chaveUsada: 'Este envio já pertence a outra mensagem. Atualize a conversa.',
    atendimentoPausado: 'A banca está com o atendimento pausado.',
    campos: 'Confira os dados informados.',
    limite: 'Muitas tentativas. Aguarde alguns minutos para tentar novamente.'
};

async function api(acao = '', dados = {}) {
    const resposta = await fetch(acao ? 'acesso.php' : 'acesso.php?atendimento=1', acao ? {
        method: 'POST', headers: {'Content-Type':'application/json','X-CSRF-Token':csrf},
        body: JSON.stringify({acao, ...dados}), signal: AbortSignal.timeout(12000)
    } : {cache:'no-store', signal: AbortSignal.timeout(12000)});
    const json = await resposta.json();
    if (json.csrf) csrf = json.csrf;
    if (!resposta.ok) throw new Error(json.erro);
    return json.dados;
}

function informar(erro, fallback = 'A conexão falhou. Tente novamente.') {
    estado.textContent = erros[erro.message] || fallback;
    if (['sessao','csrf','negado','conversaIndisponivel'].includes(erro.message)) {
        parar();
        abaConversa.hidden = true;
        areaMensagens.replaceChildren();
        texto.value = '';
        envio = null;
        if (['sessao','csrf'].includes(erro.message)) $('#entrar-atendimento').hidden = false;
    }
}

function parar() {
    clearTimeout(timer);
    ++geracao;
}

function urlAtendimento(campos = {}) {
    const p = new URLSearchParams(campos);
    if (banca) p.set('banca', banca);
    return 'atendimento.php?' + p;
}

function link(texto, destino) {
    const a = document.createElement('a');
    a.textContent = texto;
    a.href = destino;
    return a;
}

function voltarLoja(bancaLoja, ofertaLoja) {
    return link('Voltar ao anúncio', 'loja.php?' + new URLSearchParams({id:bancaLoja, oferta:ofertaLoja}) + '#oferta-' + ofertaLoja);
}

async function caixa() {
    const dados = await api('conversas', {...(banca ? {banca} : {}), ...(pagina ? {antes:pagina} : {})});
    const lista = $('#lista-conversas');
    for (const item of dados.conversas) {
        const li = document.createElement('li');
        li.append(link(item.produto + ' · ' + (banca ? item.cliente : item.vendedor), urlAtendimento({id:item.id})));
        lista.append(li);
    }
    pagina = dados.antes;
    $('#mais-conversas').hidden = !pagina;
    $('#caixa-conversas').hidden = false;
    estado.textContent = lista.children.length ? '' : 'Nenhuma conversa por aqui.';
}

const dataHora = new Intl.DateTimeFormat('pt-BR', {dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'});
const reais = new Intl.NumberFormat('pt-BR', {style:'currency',currency:'BRL'});
const numero = new Intl.NumberFormat('pt-BR');
const moeda = centavos => reais.format(centavos / 100);

function pintarMensagens(mensagens, anteriores) {
    const fragmento = document.createDocumentFragment();
    for (const m of mensagens) {
        const li = document.createElement('li');
        li.dataset.lado = m.lado;
        const autor = document.createElement('strong');
        autor.textContent = m.nome + (m.lado === 'banca' ? ' · Banca' : ' · Comprador');
        const data = document.createElement('small');
        data.textContent = dataHora.format(new Date(m.enviada.replace(' ', 'T').slice(0,23) + 'Z'));
        const corpo = document.createElement('p');
        corpo.textContent = m.texto;
        li.append(autor, data, corpo);
        fragmento.append(li);
        inicio = Math.min(inicio ?? m.numero, m.numero);
        fim = Math.max(fim ?? m.numero, m.numero);
    }
    if (anteriores) areaMensagens.prepend(fragmento);
    else areaMensagens.append(fragmento);
}

async function ler(anteriores = false, manual = false) {
    if (lendo || (document.hidden && !manual)) return;
    clearTimeout(timer);
    lendo = true;
    const atualizacao = geracao;
    try {
        const cursor = anteriores ? {antes:inicio} : (iniciada ? {depois:fim ?? 0} : {});
        const dados = await api('mensagens', {id, ...(banca ? {banca} : {}), ...cursor});
        if (atualizacao !== geracao) return;
        if (!iniciada) {
            $('#titulo-atendimento').textContent = dados.canal.produto + ' · ' + (banca ? dados.canal.cliente : dados.canal.vendedor);
            $('#voltar-atendimento').replaceChildren(link('Ver conversas', urlAtendimento()), voltarLoja(dados.canal.banca, dados.canal.oferta));
        }
        pintarMensagens(dados.mensagens, anteriores);
        if (anteriores || !iniciada) $('#anteriores').hidden = !dados.mais;
        if (manual || !iniciada || dados.mensagens.length) estado.textContent = areaMensagens.children.length ? '' : 'A conversa começa com sua primeira mensagem.';
        iniciada = true;
        abaConversa.hidden = false;
        formulario.hidden = !dados.canal.atendendo;
        if (formulario.hidden) estado.textContent = erros.atendimentoPausado;
        intervalo = dados.mensagens.length ? 12000 : Math.min(intervalo * 1.5, 45000);
    } catch (erro) {
        if (atualizacao !== geracao) return;
        informar(erro, 'Não foi possível atualizar as mensagens. Use Atualizar mensagens para tentar novamente.');
        if (!iniciada) $('#recarregar').hidden = false;
        intervalo = erro.message === 'limite' ? 120000 : Math.min(intervalo * 2, 60000);
    } finally {
        lendo = false;
        if (atualizacao === geracao && iniciada && !document.hidden) timer = setTimeout(ler, intervalo);
    }
}

function pintarCotacao(dados) {
    const termos = $('#termos');
    termos.replaceChildren();
    const data = instante => dataHora.format(new Date(instante * 1000));
    const medida = (valor, unidade) => numero.format(valor) + ' ' + unidade;
    const linhas = [
        ['Banca', dados.vendedor], ['Produto', dados.nome], ['Lote', dados.lote], ['Revisão', dados.revisao],
        ['Quantidade', dados.pacotes + ' pacote(s) · ' + medida(dados.quantidade, dados.unidade)],
        ['Conteúdo por pacote', medida(dados.conteudo, dados.unidade)], ['Preço por pacote', moeda(dados.preco)],
        ['Subtotal', moeda(dados.subtotal)], ['Modalidade', dados.modalidade === 'entrega' ? 'Entrega a combinar' : 'Retirada'],
        ['Encargos', dados.encargos === null ? 'Frete a combinar' : moeda(dados.encargos)],
        ['Total', dados.total === null ? 'A combinar após cotar o frete' : moeda(dados.total)],
        ['Janela de retirada', data(dados.retirada) + ' a ' + data(dados.ate)], ['Local de retirada', dados.ponto],
        ['Prazo do anúncio', data(dados.limite)], ['Cotação válida até', data(dados.validade)]
    ];
    for (const [nome, valor] of linhas) {
        const dt = document.createElement('dt');
        const dd = document.createElement('dd');
        dt.textContent = nome;
        dd.textContent = valor;
        termos.append(dt, dd);
    }
}

async function calcular(pacotes) {
    const botao = formCotacao.querySelector('button');
    if (botao.disabled) return;
    const modalidade = formCotacao.elements.modalidade.value;
    botao.disabled = true;
    formCotacao.elements.pacotes.disabled = true;
    formCotacao.elements.modalidade.disabled = true;
    estado.textContent = 'Calculando…';
    $('#termos').replaceChildren();
    try {
        const dados = await api('cotacaoCalcular', {oferta, revisao:Number(consulta.get('rev')),
            modalidade, ...(pacotes === undefined ? {} : {pacotes})});
        cotacaoExibida = true;
        $('#titulo-atendimento').textContent = 'Cotação · ' + dados.nome;
        $('#voltar-atendimento').replaceChildren(voltarLoja(dados.banca, dados.id));
        formCotacao.elements.pacotes.min = dados.minimo;
        formCotacao.elements.pacotes.value = dados.pacotes;
        formCotacao.elements.modalidade.querySelector('[value=entrega]').hidden = !dados.entrega;
        $('#cotacao').hidden = false;
        pintarCotacao(dados);
        estado.textContent = 'Cotação para revisão. A confirmação do pedido é uma etapa posterior.';
    } catch (erro) {
        informar(erro);
        $('#recarregar').hidden = cotacaoExibida || ['alterado','ofertaIndisponivel','campos'].includes(erro.message);
    } finally {
        formCotacao.elements.pacotes.disabled = false;
        formCotacao.elements.modalidade.disabled = false;
        botao.disabled = false;
    }
}

async function abrir() {
    $('#recarregar').hidden = true;
    try {
        const sessao = await api();
        if (cotando) {
            $('#titulo-atendimento').textContent = 'Cotação';
            if (consulta.has('loja')) $('#voltar-atendimento').replaceChildren(voltarLoja(consulta.get('loja'), oferta));
            await calcular();
            return;
        }
        if (!sessao.autenticada) { informar(new Error('sessao')); return; }
        if (oferta && !id) {
            const resposta = await api('conversaAbrir', {oferta});
            id = resposta.id;
            history.replaceState(null, '', urlAtendimento({id}));
        }
        if (id) await ler(false,true);
        else { $('#titulo-atendimento').textContent = banca ? 'Conversas da banca' : 'Minhas conversas'; await caixa(); }
    } catch (erro) {
        informar(erro);
        $('#recarregar').hidden = ['sessao','csrf','negado','campos','ofertaIndisponivel','conversaIndisponivel'].includes(erro.message);
    }
}

$('#entrar-atendimento').addEventListener('click', () => sessionStorage.setItem('agrobanc-retorno',location.href));
$('#recarregar').addEventListener('click', abrir);
$('#mais-conversas').addEventListener('click', async evento => {
    const botao = evento.currentTarget;
    botao.disabled = true;
    try { await caixa(); } catch (erro) { informar(erro); } finally { botao.disabled = false; }
});
$('#anteriores').addEventListener('click', () => ler(true,true));
$('#atualizar-mensagens').addEventListener('click', () => ler(false,true));
formCotacao.addEventListener('input', () => {
    $('#termos').replaceChildren();
    estado.textContent = 'Calcule a cotação com os dados atualizados.';
});
formCotacao.addEventListener('submit', e => {
    e.preventDefault();
    calcular(formCotacao.elements.pacotes.valueAsNumber);
});
formulario.addEventListener('submit', async e => {
    e.preventDefault();
    const botao = formulario.querySelector('button');
    if (botao.disabled || !texto.value.trim()) return;
    const textoAtual = texto.value;
    if (envio?.texto !== textoAtual) envio = {texto:textoAtual, chave:crypto.randomUUID().replaceAll('-','')};
    const atualizacao = geracao;
    botao.disabled = true;
    texto.readOnly = true;
    estado.textContent = 'Enviando…';
    try {
        await api('mensagemEnviar', {id, ...(banca ? {banca} : {}), ...envio});
        if (atualizacao !== geracao) return;
        texto.value = '';
        envio = null;
        estado.textContent = 'Mensagem enviada.';
        if (!lendo) await ler(false,true);
    } catch (erro) {
        if (atualizacao === geracao) informar(erro, 'Não foi possível confirmar o envio. Envie de novo com o mesmo texto para recuperar o resultado.');
    } finally {
        botao.disabled = false;
        texto.readOnly = false;
    }
});
document.addEventListener('visibilitychange', () => {
    if (document.hidden) clearTimeout(timer);
    else if (iniciada && !abaConversa.hidden) ler();
});
window.addEventListener('pagehide', () => {
    parar();
    areaMensagens.replaceChildren();
    texto.value = '';
    envio = null;
});
window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
abrir();
