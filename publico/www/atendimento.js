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
let abrindo = false;
let iniciada = false;
let intervalo = 12000;
let inicio;
let fim;
let envio;
let pagina;
let cotacaoExibida = false;
let ultimaCotacao;
let chaveRevisao;
let autenticada = false;
const abaConversa = $('#conversa');
const areaMensagens = $('#mensagens');
const formulario = $('#enviar');
const texto = $('#texto');
const formCotacao = $('#calcular');
const estado = $('#estado-atendimento');
const recarregar = $('#recarregar') || link('Tentar novamente', '');
if (!recarregar.isConnected) {
    recarregar.id = 'recarregar';
    estado.after(recarregar);
}
const revisar = $('#revisar-pedido') || document.createElement('button');
if (!revisar.isConnected) {
    revisar.type = 'button';
    revisar.id = 'revisar-pedido';
    revisar.textContent = 'Revisar pedido';
    revisar.hidden = true;
    $('#cotacao').append(revisar);
}
const erros = {
    arquivosAtendimento: 'Falha ao carregar os arquivos desta tela. Tente novamente.',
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
    compraIndisponivel: 'A compra direta está indisponível para esta modalidade ou revisão.',
    campos: 'Confira os dados informados.',
    limite: 'Muitas tentativas. Aguarde alguns minutos para tentar novamente.'
};

async function api(acao = '', dados = {}) {
    const {resposta, json} = await jsonAgrobanc(acao ? 'acesso.php' : 'acesso.php?atendimento=1', acao ? {
        method: 'POST', headers: {'Content-Type':'application/json','X-CSRF-Token':csrf},
        body: JSON.stringify({acao, ...dados})
    } : {cache:'no-store'});
    if (json?.csrf) csrf = json.csrf;
    if (!resposta.ok || !json?.dados) throw erroAgrobanc(resposta,json);
    return json.dados;
}

function informar(erro, fallback = 'A conexão falhou. Tente novamente.') {
    estado.textContent = erros[erro.message] || (typeof avisoRedeAgrobanc === 'function' && avisoRedeAgrobanc(erro)) || fallback;
    if (['sessao','csrf','negado','conversaIndisponivel'].includes(erro.message)) {
        parar();
        abaConversa.hidden = true;
        $('#caixa-conversas').hidden = true;
        $('#lista-conversas').replaceChildren();
        pagina = undefined;
        areaMensagens.replaceChildren();
        texto.value = '';
        envio = null;
        if (['sessao','csrf'].includes(erro.message)) {
            $('#entrar-atendimento').href = retornoContaAgrobanc.entrada();
            $('#entrar-atendimento').hidden = false;
        }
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
        const a = link(banca ? item.cliente : item.vendedor, urlAtendimento({id:item.id}));
        const produto = document.createElement('small');
        produto.textContent = item.produto;
        a.append(produto);
        li.append(a);
        lista.append(li);
    }
    pagina = dados.antes;
    $('#mais-conversas').hidden = !pagina;
    $('#caixa-conversas').hidden = false;
    estado.textContent = lista.children.length ? '' : 'Nenhuma conversa por aqui.';
}

const dataHora = new Intl.DateTimeFormat('pt-BR', {dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'});

function pintarMensagens(mensagens, anteriores) {
    const fragmento = document.createDocumentFragment();
    for (const m of mensagens) {
        const li = document.createElement('li');
        li.dataset.lado = m.lado;
        li.toggleAttribute('data-propria', m.lado === (banca ? 'banca' : 'comprador'));
        const autor = document.createElement('strong');
        autor.textContent = m.nome + (m.lado === 'banca' ? ' · Banca' : ' · Comprador');
        const data = document.createElement('time');
        data.dateTime = m.enviada.replace(' ', 'T').slice(0,23) + 'Z';
        const instante = new Date(data.dateTime);
        if (!Number.isNaN(instante.getTime())) data.textContent = dataHora.format(instante);
        const corpo = document.createElement('p');
        corpo.textContent = m.texto;
        li.append(autor, corpo, data);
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
        const altura = areaMensagens.scrollHeight;
        const posicao = areaMensagens.scrollTop;
        const acompanhar = !iniciada || altura - posicao - areaMensagens.clientHeight < 36;
        pintarMensagens(dados.mensagens, anteriores);
        if (anteriores || !iniciada) $('#anteriores').hidden = !dados.mais;
        if (manual || !iniciada || dados.mensagens.length) estado.textContent = areaMensagens.children.length ? '' : 'A conversa começa com sua primeira mensagem.';
        iniciada = true;
        abaConversa.hidden = false;
        if (anteriores) areaMensagens.scrollTop = posicao + areaMensagens.scrollHeight - altura;
        else if (acompanhar) areaMensagens.scrollTop = areaMensagens.scrollHeight;
        formulario.hidden = !dados.canal.atendendo;
        if (formulario.hidden) estado.textContent = erros.atendimentoPausado;
        intervalo = dados.mensagens.length ? 12000 : Math.min(intervalo * 1.5, 45000);
    } catch (erro) {
        if (atualizacao !== geracao) return;
        informar(erro, 'Não foi possível atualizar as mensagens. Use Atualizar mensagens para tentar novamente.');
        if (!iniciada) recarregar.hidden = !$('#entrar-atendimento').hidden;
        intervalo = erro.message === 'limite' ? 120000 : Math.min(intervalo * 2, 60000);
    } finally {
        lendo = false;
        if (atualizacao === geracao && iniciada && !document.hidden) timer = setTimeout(ler, intervalo);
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
    revisar.hidden = true;
    ultimaCotacao = null;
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
        apresentarTermos($('#termos'), dados);
        ultimaCotacao = dados;
        chaveRevisao = null;
        revisar.hidden = !dados.compraDireta || dados.total === null || dados.modalidade !== 'retirada';
        estado.textContent = 'Cotação calculada.';
    } catch (erro) {
        informar(erro);
        recarregar.hidden = cotacaoExibida || ['alterado','ofertaIndisponivel','campos'].includes(erro.message);
    } finally {
        formCotacao.elements.pacotes.disabled = false;
        formCotacao.elements.modalidade.disabled = false;
        botao.disabled = false;
    }
}

function carregarArquivo(endereco) {
    return new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = endereco;
        script.onload = resolve;
        script.onerror = () => {
            script.remove();
            reject(new Error('arquivosAtendimento'));
        };
        document.head.append(script);
    });
}

async function abrir() {
    if (abrindo) return;
    abrindo = true;
    recarregar.hidden = true;
    $('#entrar-atendimento').hidden = true;
    estado.textContent = 'Carregando…';
    try {
        if (typeof jsonAgrobanc !== 'function') await carregarArquivo('rede.js?v=1');
        if (cotando && typeof apresentarTermos !== 'function') await carregarArquivo('termos.js');
        if (typeof jsonAgrobanc !== 'function' || (cotando && typeof apresentarTermos !== 'function')) {
            throw new Error('arquivosAtendimento');
        }
        const sessao = await api();
        autenticada = sessao.autenticada;
        if (cotando) {
            $('#titulo-atendimento').textContent = 'Cotação';
            if (consulta.has('loja')) $('#voltar-atendimento').replaceChildren(voltarLoja(consulta.get('loja'), oferta));
            const retorno = Number(consulta.get('pacotes'));
            if (consulta.get('modalidade') === 'entrega') formCotacao.elements.modalidade.value = 'entrega';
            await calcular(Number.isSafeInteger(retorno) && retorno > 0 ? retorno : undefined);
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
        recarregar.hidden = ['sessao','csrf','negado','campos','ofertaIndisponivel','conversaIndisponivel'].includes(erro.message);
    } finally {
        abrindo = false;
    }
}

recarregar.addEventListener('click', evento => { evento.preventDefault(); abrir(); });
$('#mais-conversas').addEventListener('click', async evento => {
    const botao = evento.currentTarget;
    botao.disabled = true;
    try { await caixa(); } catch (erro) { informar(erro); } finally { botao.disabled = false; }
});
$('#anteriores').addEventListener('click', () => ler(true,true));
$('#atualizar-mensagens').addEventListener('click', () => ler(false,true));
formCotacao.addEventListener('input', () => {
    $('#termos').replaceChildren();
    revisar.hidden = true;
    ultimaCotacao = null;
    estado.textContent = 'Calcule a cotação com os dados atualizados.';
});
formCotacao.addEventListener('submit', e => {
    e.preventDefault();
    calcular(formCotacao.elements.pacotes.valueAsNumber);
});
revisar.addEventListener('click', async () => {
    if (!ultimaCotacao || revisar.disabled) return;
    const {id:oferta,revisao,pacotes,modalidade} = ultimaCotacao;
    if (!autenticada) {
        const destino = new URL(location.href);
        destino.searchParams.set('pacotes', pacotes);
        destino.searchParams.set('modalidade', modalidade);
        location.assign(retornoContaAgrobanc.entrada(destino));
        return;
    }
    chaveRevisao ??= chaveAcaoAgrobanc();
    revisar.disabled = true;
    formCotacao.querySelector('button').disabled = true;
    try {
        const par = consulta.get('par');
        const r = await api('pedidoRevisar', {oferta,revisao,pacotes,modalidade,chave:chaveRevisao,...(par ? {par} : {})});
        location.assign('pedido.php?intencao=' + r.intencao);
    } catch (erro) {
        informar(erro);
        if (erro.message === 'sessao' || erro.message === 'csrf') autenticada = false;
    } finally {
        revisar.disabled = false;
        formCotacao.querySelector('button').disabled = false;
    }
});
formulario.addEventListener('submit', async e => {
    e.preventDefault();
    const botao = formulario.querySelector('button');
    if (botao.disabled || !texto.value.trim()) return;
    const textoAtual = texto.value;
    if (envio?.texto !== textoAtual) envio = {texto:textoAtual, chave:chaveAcaoAgrobanc()};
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
        areaMensagens.scrollTop = areaMensagens.scrollHeight;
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
