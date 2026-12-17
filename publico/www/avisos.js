'use strict';

const parametros = new URLSearchParams(location.search);
const banca = parametros.get('banca');
const gestao = parametros.has('gestao');
const resultados = parametros.has('resultados');
const contexto = banca ? {banca} : {};
const area = document.querySelector('#acompanhamento');
const estado = document.querySelector('#estado-avisos');
const dataHora = new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'});
const formatoDia = new Intl.DateTimeFormat('sv-SE',{timeZone:'America/Sao_Paulo'});
const mensagens = {
    sessao:'Entre em Minha conta para consultar seus avisos.',
    negado:'Seu perfil não tem acesso a este painel.',
    ausente:'Este aviso expirou ou está indisponível.',
    campos:'Confira os campos informados.',
    alertaPreco:'Informe um preço por pacote válido.',
    alertasCheios:'Você atingiu o limite de alertas. Revise as suas escolhas.',
    alterado:'Este alerta mudou. Atualize a página para continuar.',
    janelaAmpla:'Selecione um período menor.',
    limite:'Aguarde alguns minutos antes de tentar novamente.'
};
const tipos = {
    pedido_confirmado:'Pedido confirmado',pedido_preparar:'Pedido em preparo',pedido_pronto:'Pedido pronto para retirada',
    pedido_saida:'Saída da mercadoria registrada',pedido_pagamento:'Pagamento declarado pela banca',
    pedido_receber:'Recebimento da mercadoria confirmado',pedido_cumprido:'Compra concluída',
    pedido_cancelar:'Pedido cancelado',pedido_estorno_integral:'Estorno integral registrado',
    caso_aberto:'Protocolo de suporte aberto',caso_resolvido:'Protocolo de suporte resolvido',
    alerta_preco:'Oferta encontrada no preço escolhido',alerta_disponibilidade:'Oferta disponível'
};
const contagens = {confirmados:'Pedidos',cumpridos:'Compras cumpridas',pendentes:'Pendentes',
    cancelados:'Cancelados',estornados:'Estornados',primeira:'Exibições na 1ª posição',
    segunda:'Exibições na 2ª posição',aberturas:'Aberturas',perdas:'Pacotes perdidos'};
let csrf = '';

function el(tag, texto) {
    const no = document.createElement(tag);
    if (texto) no.textContent = texto;
    return no;
}
function link(texto, rota, dados = {}) {
    const no = el('a',texto);
    const busca = new URLSearchParams(dados).toString();
    no.href = rota + (busca ? '?' + busca : '');
    return no;
}
function secao(titulo) {
    const no = el('section');
    no.className = 'painel-avisos';
    no.append(el('h2',titulo));
    area.append(no);
    return no;
}
function campo(rotulo, nome, controle) {
    const label = el('label',rotulo);
    controle.name = nome;
    label.append(controle);
    return label;
}
function selecionar(itens, valor) {
    const select = el('select');
    select.required = true;
    select.append(new Option('Selecione…',''));
    for (const [id,nome] of itens) select.append(new Option(nome,id));
    select.value = valor || '';
    return select;
}
function mostrarErro(erro) {
    estado.textContent = mensagens[erro.message] || 'Consulta indisponível. Atualize para tentar novamente.';
}
function executar(botao, acao) {
    return async e => {
        e.preventDefault();
        if (botao.disabled) return;
        botao.disabled = true;
        estado.textContent = '';
        try { await acao(); }
        catch (erro) { mostrarErro(erro); }
        finally { botao.disabled = false; }
    };
}
function botao(texto, acao) {
    const no = el('button',texto);
    no.type = 'button';
    no.addEventListener('click',executar(no,acao));
    return no;
}
function form(texto, campos, acao) {
    const no = el('form');
    no.method = 'post';
    no.className = 'form-suporte';
    const enviar = el('button',texto);
    no.append(...campos,enviar);
    no.addEventListener('submit',executar(enviar,()=>acao(Object.fromEntries(new FormData(no)))));
    return no;
}
function dataUTC(valor) {
    return dataHora.format(new Date(valor.replace(' ','T').slice(0,23) + 'Z'));
}

async function api(acao, dados = {}) {
    const resposta = await fetch(acao ? 'acesso.php' : 'acesso.php?atendimento=1', acao ? {
        method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...dados}),signal:AbortSignal.timeout(12000)
    } : {cache:'no-store',signal:AbortSignal.timeout(12000)});
    const json = await resposta.json();
    csrf = json.csrf || csrf;
    if (!resposta.ok) throw new Error(json.erro);
    return json.dados;
}

function avisoLink(item) {
    const texto = (tipos[item.tipo] || 'Atualização de pedido') + (item.nome ? ' · ' + item.nome : '');
    if (item.tipo.startsWith('alerta_')) {
        const destino = link(texto,'loja.php',{id:item.banca,oferta:item.recurso});
        destino.hash = 'oferta-' + item.recurso;
        return destino;
    }
    if (item.tipo.startsWith('caso_')) return link(texto,'suporte.php',{id:item.recurso,...contexto});
    return link(texto,'pedido.php',{intencao:item.recurso,...contexto});
}

async function carregarCaixa(bloco, antes = null) {
    const dados = await api('avisosListar',{...contexto,...(antes ? {antes} : {})});
    if (!antes && !dados.avisos.length) bloco.append(el('p','Nenhum aviso disponível.'));
    const lista = el('ul');
    for (const item of dados.avisos) {
        const li = el('li');
        li.append(avisoLink(item),el('small',dataUTC(item.criado)));
        if (!item.lido) {
            const ler = botao('Marcar como lido',async () => {
                await api('avisoLer',{id:item.id,...contexto});
                ler.remove();
                estado.textContent = 'Aviso marcado como lido.';
            });
            li.append(ler);
        }
        lista.append(li);
    }
    bloco.append(lista);
    if (dados.antes) {
        const mais = botao('Carregar mais avisos',async () => {
            await carregarCaixa(bloco,dados.antes);
            mais.remove();
        });
        bloco.append(mais);
    }
}

async function preferencias(bloco, dados = null) {
    dados ||= await api('alertasListar');
    bloco.replaceChildren();
    const regioes = dados.regioes.map(r=>[r.id,r.nome]);
    if (!regioes.length) {
        bloco.append(el('p','Os alertas estarão disponíveis quando houver uma região habilitada.'));
        return;
    }
    bloco.append(form('Salvar região padrão',[
        campo('Região padrão','regiao',selecionar(regioes,dados.regiao))
    ],async valores => {
        await preferencias(bloco,await api('regiaoPreferida',valores));
        estado.textContent = 'Região salva.';
    }));
    if (dados.regiao) bloco.append(link('Ver ofertas na minha região','index.php',{regiao:dados.regiao}));
    if (dados.produtos.length) {
        const tipo = selecionar([['disponibilidade','Disponibilidade'],['preco','Preço por pacote']],'disponibilidade');
        const teto = el('input');
        teto.type = 'text';
        teto.inputMode = 'decimal';
        teto.maxLength = 11;
        const preco = campo('Preço máximo por pacote (R$)','preco',teto);
        const alternar = () => {
            teto.disabled = tipo.value !== 'preco';
            teto.required = !teto.disabled;
            preco.hidden = teto.disabled;
        };
        tipo.addEventListener('change',alternar);
        alternar();
        bloco.append(form('Ativar alerta',[
            campo('Produto','produto',selecionar(dados.produtos.map(p=>[p.id,p.nome+' · '+p.unidade]))),
            campo('Região do alerta','regiao',selecionar(regioes,dados.regiao)),
            campo('Avisar sobre','tipo',tipo),preco
        ],async valores => {
            const {preco,...alerta} = valores;
            if (alerta.tipo === 'preco') {
                if (!/^\d{1,7}([.,]\d{1,2})?$/.test(preco)) throw new Error('alertaPreco');
                const [reais,centavos=''] = preco.replace(',','.').split('.');
                alerta.teto = Number(reais)*100 + Number(centavos.padEnd(2,'0'));
            }
            await preferencias(bloco,await api('alertaSalvar',alerta));
            estado.textContent = 'Alerta salvo.';
        }));
    }
    const lista = el('ul');
    for (const a of dados.alertas) {
        const li = el('li');
        const criterio = a.tipo === 'preco' ? 'até ' + (a.teto/100).toLocaleString('pt-BR',{style:'currency',currency:'BRL'}) + ' por pacote'
            : 'disponibilidade';
        li.append(el('p',a.nome+' · '+a.localidade+' · '+criterio+' · '+(a.estado==='ativo' ? 'Ativo' : 'Pausado')));
        const alterar = async novo => {
            await preferencias(bloco,await api('alertaEstado',{id:a.id,estado:novo}));
            estado.textContent = 'Alerta atualizado.';
        };
        li.append(botao(a.estado==='ativo'?'Pausar':'Retomar',()=>alterar(a.estado==='ativo'?'pausado':'ativo')),
            ' ',botao('Encerrar',()=>alterar('encerrado')));
        lista.append(li);
    }
    bloco.append(lista);
}

async function agenda(bloco) {
    const dados = await api('agendaBanca',contexto);
    const retiradas = el('ul');
    const conversas = el('ul');
    bloco.append(el('h3','Retiradas a preparar'),retiradas,el('h3','Conversas aguardando resposta'),conversas);
    for (const p of dados.retiradas) {
        const li = el('li');
        li.append(link(p.termos.nome,'pedido.php',{intencao:p.intencao,...contexto}),
            el('small',dataHora.format(new Date(p.termos.retirada*1000))+' · '+p.termos.pacotes+' pacote(s)'));
        retiradas.append(li);
    }
    for (const c of dados.conversas) {
        const li = el('li');
        li.append(link(c.produto+' · '+c.cliente,'atendimento.php',{id:c.id,...contexto}));
        conversas.append(li);
    }
    if (!retiradas.children.length) retiradas.append(el('li','Nenhuma retirada pendente.'));
    if (!conversas.children.length) conversas.append(el('li','Nenhuma conversa aguardando resposta.'));
    if (dados.maisRetiradas) retiradas.append(link('Ver todos os pedidos','pedido.php',contexto));
    if (dados.maisConversas) conversas.append(link('Ver todas as conversas','atendimento.php',contexto));
}

function camposPeriodo() {
    return [['Início','inicio',6],['Fim','fim',0]].map(([rotulo,nome,dias]) => {
        const input = el('input');
        input.type = 'date';
        input.value = formatoDia.format(new Date(Date.now()-dias*86400000));
        input.required = true;
        return campo(rotulo,nome,input);
    });
}

function relatorio(bloco) {
    const resposta = el('div');
    resposta.setAttribute('aria-live','polite');
    bloco.append(form('Consultar período',camposPeriodo(),async valores => {
        const dados = await api(banca ? 'resultadosBanca' : 'resultadosComprador',{...contexto,...valores});
        resposta.replaceChildren();
        const linhas = dados.produtos || [dados.resultado];
        if (!linhas.length) resposta.append(el('p','Sem atividade no período.'));
        for (const linha of linhas) {
            if (linha.nome) resposta.append(el('h3',linha.nome));
            const dl = el('dl');
            for (const [chave,rotulo] of Object.entries(contagens)) {
                if (chave in linha) dl.append(el('dt',rotulo),el('dd',String(linha[chave])));
            }
            resposta.append(dl);
        }
    }),resposta);
}

function resumoOperacional(bloco) {
    const moeda = new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
    const custos = {hospedagem:'Hospedagem',arquivos:'Arquivos',avisos:'Avisos',suporte:'Suporte',teto:'Teto do período'};
    const despesas = el('fieldset');
    despesas.className = 'custos-operacao';
    despesas.append(el('legend','Custos do período (R$)'));
    despesas.append(el('p','Preencha os cinco campos para calcular o custo. Informe zero quando não houver despesa.'));
    for (const [nome,rotulo] of Object.entries(custos)) {
        const entrada = el('input');
        entrada.inputMode = 'decimal';
        entrada.maxLength = 12;
        despesas.append(campo(rotulo,nome,entrada));
    }
    const resposta = el('div');
    resposta.setAttribute('aria-live','polite');
    const filtro = form('Consultar operação',[...camposPeriodo(),despesas],async valores => {
        const {inicio,fim,...entradas} = valores;
        const gastos = {};
        if (Object.values(entradas).some(v=>v.trim() !== '')) {
            for (const [nome,valor] of Object.entries(entradas)) {
                const partes = /^(\d{1,8})(?:[,.](\d{1,2}))?$/.exec(valor.trim());
                if (!partes) throw new Error('campos');
                gastos[nome] = Number(partes[1])*100+Number((partes[2] || '').padEnd(2,'0'));
            }
        }
        const dados = await api('resultadosOperacao',{inicio,fim,...(Object.keys(gastos).length ? {custos:gastos} : {})});
        const {elegiveis,comVenda} = dados.participacao;
        resposta.replaceChildren(el('h3','Participação e pedidos'),
            el('p',elegiveis ? `${comVenda} de ${elegiveis} bancas atualmente elegíveis com compra cumprida no período.`
                : 'Sem bancas elegíveis no momento.'));
        const resumo = el('dl');
        for (const [nome,valor] of Object.entries(dados.resultado)) {
            resumo.append(el('dt',contagens[nome]),el('dd',String(valor)));
        }
        resposta.append(resumo);
        if (dados.custos) {
            const c = dados.custos;
            resposta.append(el('h3','Custos da operação'),el('p',`Total de ${moeda.format(c.total/100)} · teto de ${moeda.format(c.teto/100)}.`),
                el('p',c.porCompra === null ? 'Sem compras cumpridas para calcular o custo unitário.'
                    : `Custo por compra cumprida · ${moeda.format(c.porCompra/100)}.`));
            if (c.acimaDoTeto) resposta.append(el('strong','Gastos acima do teto informado.'));
        }
        resposta.append(el('h3','Atividade por região e categoria'));
        if (!dados.recortes.length) resposta.append(el('p','Sem atividade no período.'));
        for (const linha of dados.recortes) {
            resposta.append(el('h4',`${linha.regiao} · ${linha.categoria}`),el('p',
                `1ª posição ${linha.primeira} · 2ª posição ${linha.segunda} · perdas ${linha.perdas} · cancelamentos ${linha.cancelados} · estornos ${linha.estornados}`));
        }
        resposta.append(el('h3','Abastecimento por região e produto'));
        if (!dados.abastecimento.length) resposta.append(el('p','Sem consultas registradas no período.'));
        for (const linha of dados.abastecimento) {
            resposta.append(el('h4',`${linha.regiao} · ${linha.produto} (${linha.unidade})`),el('p',
                `Zero opções ${linha.zero} · uma ${linha.uma} · várias ${linha.varias} · sem estoque ${linha.semEstoque}`));
        }
        if (dados.maisAbastecimento) resposta.append(el('p','Exibindo os 50 primeiros resultados. Consulte um período menor para reduzir a lista.'));
    });
    filtro.classList.add('form-operacao');
    bloco.append(filtro,resposta);
}

async function operacao(bloco) {
    const dados = await api('avisosOperacao');
    bloco.replaceChildren(
        el('p',dados.rotina.ultima ? 'Último lote em '+dataUTC(dados.rotina.ultima)+' · '+dados.rotina.duracao_ms+' ms'
            : 'Nenhum lote executado.'),
        el('p',dados.fila.total+' eventos pendentes · '+(dados.fila.atrasados || 0)+' acima de 30 minutos · '+(dados.fila.emReenvio || 0)+' em reenvio.'),
        el('p',dados.lotes+' lotes em conferência · '+dados.parados+' pedidos com janela encerrada.'),
        botao('Processar um lote',async () => {
            const r = await api('avisosProcessar');
            await operacao(bloco);
            estado.textContent = r.ocupado ? 'Outro lote está em processamento.'
                : r.tratados+' eventos tratados · '+r.alertas+' alertas criados · '+r.falhas+' falhas para reenvio.';
        }));
}

(async () => {
    try {
        if (!(await api()).autenticada) throw new Error('sessao');
        estado.textContent = '';
        if (resultados) {
            if ((await api('estado')).funcao !== 'auditoria') throw new Error('negado');
            document.querySelector('#titulo-avisos').textContent = 'Resultados da operação';
            resumoOperacional(secao('Consulta por período'));
            return;
        }
        if (gestao) {
            document.querySelector('#titulo-avisos').textContent = 'Operação dos avisos';
            await operacao(secao('Fila de eventos'));
            return;
        }
        await carregarCaixa(secao('Avisos'));
        if (banca) await agenda(secao('Agenda da banca'));
        else {
            const grupo = secao('Localidade e alertas');
            const bloco = el('div');
            grupo.append(bloco);
            await preferencias(bloco);
        }
        relatorio(secao(banca ? 'Resultados da banca' : 'Minhas compras'));
    } catch (erro) { mostrarErro(erro); }
})();
