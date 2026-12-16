'use strict';

const busca = new URLSearchParams(location.search);
const $ = seletor => document.querySelector(seletor);
const area = $('#suporte');
const status = $('#estado-atendimento');
const contexto = busca.has('gestao') ? {gestao:true} : busca.has('banca') ? {banca:busca.get('banca')} : {};
const tipo = {retirada:'Divergência na retirada',cancelamento:'Cancelamento',pagamento:'Pagamento ou estorno',
    devolucao:'Devolução de mercadoria',falta:'Falta física'};
const situacao = {aberto:'Aberto',em_atendimento:'Em atendimento',resolvido:'Resolvido'};
const acao = {abrir:'Protocolo aberto',assumir:'Atendimento atribuído',comentar:'Observação',devolver:'Pacotes em quarentena',resolver:'Desfecho'};
const desfechos = {orientado:'Orientação registrada',cancelado:'Pedido cancelado',estornado:'Estorno integral conferido',
    devolucao_avaliada:'Devolução avaliada em quarentena'};
const papeis = {comprador:'Comprador',banca:'Banca',suporte:'Suporte'};
const erros = {ausente:'Protocolo indisponível para esta conta.',negado:'Sua sessão ou função não tem acesso a este atendimento.',
    casoJaAberto:'Já existe um protocolo aberto para esse motivo. Abra Ver protocolos para acrescentar sua observação.',
    casoIndisponivel:'A ação está indisponível para o estado atual do protocolo.',
    transicaoIndisponivel:'O estado do pedido impede este desfecho. Confira o pagamento e a retirada.',
    devolucaoRegistrada:'O pedido já tem uma devolução em quarentena.',
    chaveUsada:'Os dados deste reenvio mudaram. Confira a situação do protocolo.',
    campos:'Confira os campos informados.',limite:'Aguarde alguns minutos antes de consultar novamente.'};
let csrf = '';

function el(tag,texto) {
    const no = document.createElement(tag);
    if (texto) no.textContent = texto;
    return no;
}
function link(texto,url) {
    const no = el('a',texto);
    no.href = url;
    return no;
}
function destino(dados = {}) {
    return 'suporte.php?' + new URLSearchParams({...contexto,...dados});
}
function local(utc) {
    return new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'})
        .format(new Date(utc.replace(' ','T').slice(0,23) + 'Z'));
}
async function api(acao,dados = {}) {
    const r = await fetch(acao ? 'acesso.php' : 'acesso.php?atendimento=1', acao ? {
        method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...contexto,...dados}),signal:AbortSignal.timeout(12000)
    } : {cache:'no-store',signal:AbortSignal.timeout(12000)});
    const json = await r.json();
    csrf = json.csrf || csrf;
    if (!r.ok) throw new Error(json.erro);
    return json.dados;
}
function msg(erro) {
    status.textContent = erros[erro.message] || 'Resposta indisponível. Consulte o protocolo ou tente novamente com os mesmos dados.';
    if (['sessao','csrf','negado','ausente'].includes(erro.message)) area.replaceChildren();
    if (['sessao','csrf'].includes(erro.message)) {
        const entrar = link('Entrar para continuar','conta.php?voltar=feira');
        entrar.addEventListener('click',() => sessionStorage.setItem('agrobanc-retorno',location.href));
        area.append(entrar);
    }
}
function campo(rotulo,no,nome) {
    const label = el('label',rotulo);
    no.name = nome;
    label.append(no);
    return label;
}
function escolha(opcoes) {
    const no = el('select');
    for (const [v,nome] of Object.entries(opcoes)) {
        const opcao = el('option',nome);
        opcao.value = v;
        no.append(opcao);
    }
    return no;
}
function formulario(rotulo,campos,preparar,enviar) {
    const form = el('form');
    form.className = 'form-suporte';
    const botao = el('button',rotulo);
    form.append(...campos,botao);
    let chave;
    let pedido;
    form.addEventListener('submit',async e => {
        e.preventDefault();
        if (botao.disabled) return;
        const valores = preparar(Object.fromEntries(new FormData(form)));
        const conteudo = JSON.stringify(valores);
        if (conteudo !== pedido) chave = crypto.randomUUID().replaceAll('-','');
        pedido = conteudo;
        botao.disabled = true;
        status.textContent = 'Registrando…';
        try { await enviar({...valores,chave}); }
        catch (erro) { msg(erro); }
        finally { botao.disabled = false; }
    });
    return form;
}
function nota(rotulo) {
    const no = el('textarea');
    no.required = true;
    no.rows = 3;
    no.maxLength = 600;
    return campo(rotulo,no,'texto');
}
function mostrarCaso(caso) {
    $('#titulo-suporte').textContent = tipo[caso.tipo];
    status.textContent = 'Protocolo ' + caso.id + ' · ' + situacao[caso.status] + ' · Prazo ' + local(caso.prazo);
    area.replaceChildren();
    const navegacao = $('#voltar-atendimento');
    navegacao.replaceChildren(link('Ver protocolos',destino()));
    if (!contexto.gestao) {
        const query = new URLSearchParams({intencao:caso.intencao,...contexto});
        navegacao.append(link('Voltar ao pedido','pedido.php?' + query));
    }
    if (caso.pedidoEstado) {
        const p = caso.pedidoEstado;
        area.append(el('p','Pedido ' + caso.pedido + ' · ' + ({confirmado:'Confirmado',preparo:'Em preparo',pronto:'Pronto',
            entregue:'Saída registrada',concluido:'Concluído',cancelado:'Cancelado'}[p.fase]) + ' · ' +
            ({pendente:'Pagamento pendente',declarado:'Pagamento declarado',estorno_integral:'Estorno registrado'}[p.pagamento])));
    }
    if (caso.historico.length) {
        const lista = el('ol');
        for (const item of caso.historico) {
            const li = el('li');
            li.append(el('strong',acao[item.acao] + ' · ' + papeis[item.lado]),
                el('small',local(item.criado)),el('p',item.texto));
            if (item.desfecho) li.append(el('p',desfechos[item.desfecho]));
            if (item.quantidade) li.append(el('p',item.quantidade + ' pacote(s)'));
            lista.append(li);
        }
        area.append(lista);
    }
    const enviar = operacao => async dados => {
        mostrarCaso(await api('casoRegistrar',{...dados,id:caso.id,operacao}));
    };
    if (caso.acoes.includes('assumir')) area.append(formulario('Assumir protocolo',[],d=>d,enviar('assumir')));
    if (caso.acoes.includes('comentar')) area.append(formulario('Adicionar observação',[nota('Observação compartilhada com as partes')],d=>d,enviar('comentar')));
    if (caso.acoes.includes('devolver')) {
        const pacotes = el('input');
        pacotes.type = 'number';
        pacotes.min = 1;
        pacotes.required = true;
        area.append(formulario('Registrar devolução em quarentena',[campo('Pacotes recebidos',pacotes,'quantidade'),nota('Condição observada')],d=>d,enviar('devolver')));
    }
    if (caso.acoes.includes('resolver')) {
        const conferido = el('input');
        conferido.type = 'checkbox';
        area.append(formulario('Registrar desfecho',[
            campo('Desfecho',escolha(desfechos),'desfecho'),nota('Justificativa compartilhada com as partes'),
            campo('Conferi que o estorno integral foi efetuado fora do Agrobanc',conferido,'estornoConferido')
        ],d=>({...d,estornoConferido:d.estornoConferido === 'on'}),enviar('resolver')));
    }
}
async function lista(antes) {
    const dados = await api('casosListar',antes ? {antes} : {});
    status.textContent = !antes && !dados.casos.length ? 'Nenhum protocolo disponível.' : '';
    const ul = el('ul');
    for (const c of dados.casos) {
        const li = el('li');
        li.append(link(tipo[c.tipo] + ' · ' + c.id,destino({id:c.id})),el('small',situacao[c.status] + ' · Prazo ' + local(c.prazo)));
        ul.append(li);
    }
    area.append(ul);
    if (dados.antes) {
        const mais = el('button','Carregar mais protocolos');
        mais.addEventListener('click',async () => {
            mais.disabled = true;
            try { await lista(dados.antes); mais.remove(); }
            catch (erro) { msg(erro); mais.disabled = false; }
        });
        area.append(mais);
    }
}
(async () => {
    try {
        if (!(await api()).autenticada) throw new Error('sessao');
        if (busca.has('id')) {
            mostrarCaso(await api('casoConsultar',{id:busca.get('id')}));
        } else if (busca.has('pedido') && !contexto.gestao) {
            status.textContent = 'Descreva o ocorrido. A observação fica visível para as partes e para o suporte atribuído.';
            const {falta,...motivos} = tipo;
            area.append(formulario('Abrir protocolo',[campo('Motivo',escolha(motivos),'tipo'),nota('O que aconteceu?')],d=>d,
                async dados => {
                    const criado = await api('casoAbrir',{...dados,pedido:busca.get('pedido')});
                    history.replaceState(null,'',destino({id:criado.id}));
                    mostrarCaso(await api('casoConsultar',{id:criado.id}));
                }));
        } else {
            if (contexto.gestao) $('#titulo-suporte').textContent = 'Fila de protocolos';
            await lista();
        }
    } catch (erro) { msg(erro); }
})();
window.addEventListener('pageshow',e=>{ if (e.persisted) location.reload(); });
