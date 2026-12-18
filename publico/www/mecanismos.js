'use strict';

const pagina = document.querySelector('#gestao-mecanismos');
const estado = document.querySelector('#estado-mecanismos');
const moeda = new Intl.NumberFormat('pt-BR',{style:'currency',currency:'BRL'});
const data = new Intl.DateTimeFormat('pt-BR',{dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'});
const percentual = new Intl.NumberFormat('pt-BR',{style:'percent',maximumFractionDigits:2});
const erros = {sessao:'Entre em Minha conta e eleve a sessão com a chave de acesso.',
    negado:'A sessão atual não permite esta ação.',homologacao:'O painel precisa ser habilitado na instalação de homologação.',
    alterado:'Outra operação alterou a versão vigente. Recarregue o painel.',
    autoaprovacao:'O autor precisa de um revisor diferente.',versaoInvalida:'Confira a vigência, a simulação e a aprovação da versão.',
    campos:'Confira os campos informados.'};
let csrf = '';

function el(tag, texto) {
    const no = document.createElement(tag);
    if (texto !== undefined) no.textContent = texto;
    return no;
}

async function api(acao, dados = {}) {
    const resposta = await fetch('acesso.php',acao ? {method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...dados}),signal:AbortSignal.timeout(12000)} : {cache:'no-store',signal:AbortSignal.timeout(12000)});
    const json = await resposta.json();
    csrf = json.csrf || csrf;
    if (!resposta.ok) throw new Error(json.erro);
    return json.dados;
}

async function executar(botao, acao, dados, receber) {
    if (botao.disabled) return;
    botao.disabled = true;
    estado.textContent = '';
    try { await receber(await api(acao,dados)); }
    catch (erro) { estado.textContent = erros[erro.message] || 'A consulta está indisponível. Tente novamente.'; }
    finally { botao.disabled = false; }
}

function botao(rotulo, acao, dados, receber) {
    const no = el('button',rotulo);
    no.type = 'button';
    no.addEventListener('click',()=>executar(no,acao,dados,receber));
    return no;
}

function campo(rotulo, nome, opcoes) {
    const label = el('label',rotulo);
    const entrada = el('input');
    Object.assign(entrada,{name:nome,required:true,...opcoes});
    label.append(entrada);
    return label;
}

function formulario(rotulo, campos, acao, fixos, converter = d=>d) {
    const form = el('form');
    form.method = 'post';
    form.className = 'form-suporte';
    const enviar = el('button',rotulo);
    form.append(...campos,enviar);
    form.addEventListener('submit',e=>{
        e.preventDefault();
        executar(enviar,acao,{...fixos,...converter(Object.fromEntries(new FormData(form)))},salvar);
    });
    return form;
}

async function salvar(dados) {
    await carregar();
    estado.textContent = 'Operação registrada · ' + dados.decisao;
}

function resultado(bloco, titulo, d) {
    const nomes = {menor:'Menor preço',normal:'Retirada no horário normal',antecipada:'Retirada antecipada'};
    bloco.append(el('h4',titulo),el('p','D05 · '+d.D05.ordem.map(id=>nomes[id]).join(' → ')),
        el('p','D08 · Benefício fictício de '+moeda.format(d.D08.beneficio/100)+' em uma compra de R$ 10,00.'));
}

function limites(v) {
    return 'Teto de antecipação '+percentual.format(v.teto/10000)+' · bônus fictício '+moeda.format(v.bonus/100);
}

function motivo() {
    return campo('Justificativa','motivo',{maxLength:500});
}

async function carregar() {
    const dados = await api('mecanismoPainel');
    const {papel,ponteiro,versoes,eventos} = dados;
    const revisao = ponteiro.revisao;
    const atual = versoes.find(v=>v.id===ponteiro.ativa && v.fim*1000>Date.now());
    const simulacao = el('section');
    simulacao.setAttribute('aria-live','polite');
    pagina.replaceChildren(el('h2','Pacote vigente'),el('p',atual ? `${limites(atual)} · até ${data.format(atual.fim*1000)}` : 'Pacote de referência'),
        botao('Simular pacote vigente','mecanismoSimularVigente',{}, r=>{
            simulacao.replaceChildren();
            resultado(simulacao,limites(r),r.simulacao);
        }),simulacao);
    if (papel==='mecanismo_operador') {
        if (atual) pagina.append(formulario('Pausar versão',[motivo()],'mecanismoPausar',{revisao}));
        if (ponteiro.ativa!==ponteiro.anterior) pagina.append(formulario('Restaurar pacote anterior',[motivo()],'mecanismoReverter',{revisao}));
    }
    if (papel==='mecanismo_autor') {
        pagina.append(el('h2','Nova versão'),formulario('Criar versão',[
            campo('Teto de antecipação (%)','teto',{type:'number',min:0,max:100,step:0.01,value:'5'}),
            campo('Bônus fictício por pedido (R$)','bonus',{type:'number',min:0,max:1000000,step:0.01,value:'0'}),
            campo('Vigência em dias desde a criação','dias',{type:'number',min:1,max:30,value:'7'})
        ],'mecanismoCriar',{},d=>({teto:Math.round(Number(d.teto)*100),bonus:Math.round(Number(d.bonus)*100),dias:Number(d.dias)})));
    }
    pagina.append(el('h2','Versões recentes'));
    if (!versoes.length) pagina.append(el('p','Nenhuma versão criada.'));
    for (const v of versoes) {
        const bloco = el('details');
        const vigente = v.fim*1000>Date.now();
        const rotulo = !vigente ? 'Expirada' : v.id===ponteiro.ativa ? 'Vigente'
            : v.aprovada ? 'Aprovada' : v.ensaiada ? 'Simulada' : 'Rascunho';
        bloco.append(el('summary',`${rotulo} · ${limites(v)}`),el('p','Válida até '+data.format(v.fim*1000)),el('p','Identificador · '+v.id));
        if (v.parecer) bloco.append(el('p',v.parecer));
        const comparacao = el('section');
        comparacao.setAttribute('aria-live','polite');
        if (v.ensaiada) bloco.append(botao('Ver comparação do ensaio','mecanismoVerEnsaio',{id:v.id},r=>{
            comparacao.replaceChildren();
            for (const [titulo,itens] of [['Referência',r.referencia],['Versão',r.ensaio]]) {
                resultado(comparacao,titulo,{D05:itens.D05.valores,D08:itens.D08.valores});
            }
            comparacao.append(el('p','Resumo do conteúdo · '+r.resumo));
        }),comparacao);
        if (vigente && papel==='mecanismo_analista' && !v.ensaiada) {
            bloco.append(botao('Registrar simulação','mecanismoEnsaiar',{id:v.id},salvar));
        }
        if (vigente && papel==='mecanismo_aprovador' && v.ensaiada && !v.aprovada && !v.propria) {
            bloco.append(formulario('Aprovar versão',[motivo()],'mecanismoAprovar',{id:v.id}));
        }
        if (vigente && papel==='mecanismo_operador' && v.aprovada && v.id!==ponteiro.ativa) {
            bloco.append(formulario('Ativar em homologação',[motivo()],'mecanismoAtivar',{id:v.id,revisao}));
        }
        pagina.append(bloco);
    }
    if (!eventos.length) return;
    const lista = el('ul');
    for (const evento of eventos) {
        const li = el('li',`${evento.acao} · ${data.format(new Date(evento.instante.replace(' ','T').slice(0,23)+'Z'))} · ${evento.versao || 'Referência'}`);
        if (evento.motivo) li.append(el('p',evento.motivo));
        if (papel==='auditoria') {
            const detalhes = el('pre');
            li.append(botao('Reproduzir decisão','mecanismoAuditar',{id:evento.decisao},r=>{
                detalhes.textContent = JSON.stringify(r.decisao,null,2);
            }),detalhes);
        }
        lista.append(li);
    }
    pagina.append(el('h2','Histórico'),lista);
}

(async () => {
    try { await api(); await carregar(); estado.textContent = ''; }
    catch (erro) { estado.textContent = erros[erro.message] || 'A consulta está indisponível. Tente novamente.'; }
})();
