'use strict';
const tela = document.querySelector('#conteudo');
const aviso = document.querySelector('#aviso');
const repetirConta = document.querySelector('#repetir-conta') || elemento('a', 'Tentar novamente');
if (!repetirConta.isConnected) {
    repetirConta.id = 'repetir-conta';
    repetirConta.href = '';
    aviso.after(repetirConta);
}
const mensagens = {
    janelaAmpla: 'Reduza o período da consulta.',
    loteBloqueado: 'Este lote está em conferência física.',
    contagemDivergente: 'Confira o saldo registrado e o número de pacotes contados.',
    saldoComprometido: 'Este ajuste deixaria o estoque abaixo dos pacotes comprometidos.',
    condicoes: 'Confira a habilitação da banca e da região, a foto, o prazo e o saldo para publicação.',
    imagem: 'Use uma foto JPEG, PNG ou WebP válida, com até 4 MB.',
    imagemEmUso: 'A foto está associada ao perfil ou a uma revisão. O histórico foi preservado.',
    imagemIndisponivel: 'O servidor precisa do recurso de imagens GD com WebP.',
    limiteImagens: 'Limite de fotos atingido. Remova uma foto sem vínculos.',
    datas: 'Use o horário de Brasília. O prazo deve ser futuro e terminar até o início da retirada.',
    alterado: 'O cadastro já existe ou os dados mudaram. Atualize a tela e confira os dados.',
    duplicado: 'Já existe um registro com esses dados.',
    limite: 'Muitas tentativas. Aguarde 15 minutos e tente novamente.',
    credenciais: 'Confira o e-mail e a senha.',
    codigo: 'Este link já foi usado ou venceu. Solicite outro.',
    chave: 'Não foi possível confirmar a chave. Tente novamente ou use sua senha.',
    campos: 'Confira os campos informados.',
    categoriaUnidade: 'Escolha uma categoria com a mesma unidade do produto ou use outro nome na nova categoria.',
    senha: 'Escolha uma senha com 12 a 128 caracteres.',
    sessao: 'Sessão encerrada. Entre novamente.',
    csrf: 'A sessão mudou. Atualize a página para continuar.',
    negado: 'Acesso indisponível para esta conta ou perfil.',
    limiteChaves: 'Você já tem dez chaves. Remova uma antes de continuar.',
    envio: 'O serviço de e-mail está indisponível. Tente mais tarde.'
};
const suporta = window.isSecureContext && window.PublicKeyCredential && navigator.credentials;
let csrf = '';
let ocupado = false;
let conta = {};
const link = /^#(confirmar|redefinir)\/([0-9a-f]{64})$/.exec(location.hash);
if (location.hash) history.replaceState(null, '', location.pathname + location.search);

function elemento(tag, texto, classe) {
    const el = document.createElement(tag);
    if (texto) el.textContent = texto;
    if (classe) el.className = classe;
    return el;
}
function informar(texto, erro = false) {
    aviso.textContent = texto;
    aviso.classList.toggle('erro', erro);
    if (texto) aviso.focus();
}
async function api(acao, dados = {}) {
    const {resposta, json} = await jsonAgrobanc(acao === 'foto' ? 'acesso.php?foto=1' : 'acesso.php', acao === 'estado' ? {cache: 'no-store'} : {
        method: 'POST', headers: {'Content-Type': 'application/json', 'X-CSRF-Token': csrf},
        body: JSON.stringify({...dados, acao})
    }, acao === 'foto' ? 20000 : 12000);
    if (json?.csrf) csrf = json.csrf;
    if (!resposta.ok || !json?.dados) throw erroAgrobanc(resposta,json);
    return json.dados;
}
async function executar(fn) {
    if (ocupado) return;
    ocupado = true;
    tela.setAttribute('aria-busy', 'true');
    informar('');
    const botoes = tela.querySelectorAll('button');
    botoes.forEach(b => b.disabled = true);
    try {
        await fn();
    } catch (e) {
        if (['sessao', 'csrf'].includes(e.codigo)) {
            try { await atualizar(); } catch { tela.replaceChildren(); }
        }
        if (e.name === 'NotAllowedError' || e.name === 'AbortError') {
            informar('A operação foi cancelada ou expirou. Você pode tentar novamente.', true);
        } else {
            informar(mensagens[e.codigo] || avisoRedeAgrobanc(e) || 'Não foi possível concluir. Tente novamente.', true);
        }
    } finally {
        botoes.forEach(b => b.disabled = false);
        tela.setAttribute('aria-busy', 'false');
        ocupado = false;
    }
}
function botao(texto, fn) {
    const b = elemento('button', texto, 'alternativa');
    b.type = 'button';
    b.onclick = () => executar(fn);
    return b;
}
function secao(titulo) {
    const d = elemento('details');
    d.append(elemento('summary', titulo));
    tela.append(d);
    return d;
}
const campos = {
    email: ['E-mail', 'email', 'email', 254],
    nome: ['Nome de exibição', 'text', 'nickname', 80],
    senha: ['Senha', 'password', 'current-password', 128],
    nova: ['Nova senha · mínimo de 12 caracteres', 'password', 'new-password', 128],
    apelido: ['Nome da chave', 'text', 'off', 48],
    banca: ['Nome da banca', 'text', 'off', 80],
    justificativa: ['Justificativa interna', 'text', 'off', 500],
    resposta: ['Resposta ao titular', 'text', 'off', 1000]
};
function formulario(titulo, itens, fn) {
    const form = elemento('form');
    form.method = 'post';
    for (const item of itens) {
        const [rotulo, tipo, auto, max] = campos[item];
        const label = elemento('label', rotulo);
        const input = elemento('input');
        Object.assign(input, {name: item, required: true, type: tipo, autocomplete: auto, maxLength: max});
        if (item === 'nova') input.minLength = 12;
        label.append(input);
        form.append(label);
    }
    form.append(elemento('button', titulo));
    form.onsubmit = event => {
        event.preventDefault();
        const dados = Object.fromEntries(new FormData(form));
        form.querySelectorAll('[type=password]').forEach(i => i.value = '');
        executar(() => fn(dados));
    };
    return form;
}
function abrir(titulo) {
    const h = elemento('h1', titulo);
    h.tabIndex = -1;
    tela.replaceChildren(h);
    h.focus({preventScroll: true});
}
async function salvar(acao, dados, texto = 'Alteração concluída.') {
    await api(acao, dados);
    await atualizar();
    informar(texto);
}
function pedir(acao) {
    abrir(acao === 'cadastro' ? 'Criar conta' : 'Recuperar acesso');
    tela.append(elemento('p', 'Enviaremos um link de uso único, válido por 15 minutos.'),
        formulario('Enviar link', ['email'], async d => {
            await api(acao, d);
            entrada();
            informar('Confira sua caixa de entrada e a pasta de spam. Se o endereço estiver apto, você receberá o link.');
        }), botao('Voltar', entrada));
}
function entrada() {
    abrir('Entrar no Agrobanc');
    tela.append(formulario('Entrar', ['email', 'senha'], d => salvar('entrar', d, '')));
    tela.append(botao('Criar conta', () => pedir('cadastro')), botao('Esqueci minha senha', () => pedir('recuperar')));
}
function decodificar(url) {
    const s = url.replaceAll('-', '+').replaceAll('_', '/');
    return Uint8Array.from(atob(s.padEnd(Math.ceil(s.length / 4) * 4, '=')), c => c.charCodeAt(0));
}
function codificar(buffer) {
    if (!buffer) return null;
    return btoa(String.fromCharCode(...new Uint8Array(buffer))).replaceAll('+', '-').replaceAll('/', '_').replace(/=+$/, '');
}
async function chave(uso, campos = {}) {
    const {opcoes} = await api('opcoes', {uso, senha: campos.senha, nome: campos.apelido});
    opcoes.challenge = decodificar(opcoes.challenge);
    if (opcoes.user) opcoes.user.id = decodificar(opcoes.user.id);
    for (const item of [...(opcoes.excludeCredentials || []), ...(opcoes.allowCredentials || [])]) {
        item.id = decodificar(item.id);
    }
    const registro = uso === 'registrar';
    const cred = await navigator.credentials[registro ? 'create' : 'get']({publicKey: opcoes});
    const r = cred.response;
    await salvar('provar', {uso, credencial: codificar(cred.rawId), cliente: codificar(r.clientDataJSON),
        atestado: codificar(r.attestationObject), titular: codificar(r.userHandle),
        autenticador: codificar(r.authenticatorData), assinatura: codificar(r.signature)}, registro ? 'Chave adicionada.' : '');
}
function item(secao, texto) {
    const bloco = elemento('div', texto, 'item');
    secao.append(bloco);
    return bloco;
}
async function painel(funcao) {
    const acao = {privacidade: 'solicitacoes', acessos: 'operadores', auditoria: 'auditoria'}[funcao];
    tela.append(elemento('h2', 'Administração · ' + funcao));
    if (funcao === 'suporte') {
        const fila = elemento('a','Fila de protocolos');
        fila.href = 'suporte.php?gestao=1';
        const operacao = elemento('a','Operação dos avisos');
        operacao.href = 'avisos.php?gestao=1';
        tela.append(fila, ' ', operacao);
        return;
    }
    if (funcao === 'moderacao') return administrarCatalogo();
    if (funcao.startsWith('mecanismo_') || funcao === 'auditoria') {
        const mecanismos = elemento('a','Mecanismos em homologação');
        mecanismos.href = 'mecanismos.php';
        tela.append(mecanismos);
        if (funcao !== 'auditoria') return;
        tela.append(' ');
    }
    if (funcao === 'auditoria') {
        const operacao = elemento('a','Resultados da operação');
        operacao.href = 'avisos.php?resultados=1';
        tela.append(operacao);
        const resultado = elemento('pre');
        resultado.setAttribute('aria-live', 'polite');
        resultado.className = 'auditoria-comparacao';
        tela.append(formCatalogo('Reproduzir comparação', [
            controle('Identificador da comparação', 'id', {max: 64})
        ], async d => {
            resultado.textContent = JSON.stringify(await api('comparacaoAuditar', d), null, 2);
        }), resultado);
        const decisaoPedido = elemento('pre');
        decisaoPedido.className = 'auditoria-comparacao';
        decisaoPedido.setAttribute('aria-live','polite');
        tela.append(formCatalogo('Reproduzir decisão do pedido', [
            controle('Identificador do pedido', 'id', {max:32})
        ], async d => {
            decisaoPedido.textContent = JSON.stringify(await api('pedidoAuditar',d), null, 2);
        }), decisaoPedido);
        const indicadores = elemento('div');
        indicadores.setAttribute('aria-live','polite');
        tela.append(formCatalogo('Apurar compras por período', [
            controle('Início do período', 'inicio', {tipo:'date'}),
            controle('Último dia do período', 'fim', {tipo:'date'}),
        ], async d => {
            const {resultado:r} = await api('pedidoIndicadores',d);
            indicadores.replaceChildren();
            for (const [rotulo, valor] of [['Pedidos confirmados',r.confirmados],['Compras cumpridas',r.cumpridos],
                ['Compradores distintos atendidos',r.atendidos],['Pedidos pendentes',r.pendentes],
                ['Cancelados',r.cancelados],['Estornos integrais',r.estornados],['Saídas por venda externa',r.vendasExternas],
                ['Origem direta',r.origens.direta],['Origem em comparação',r.origens.comparacao],['Origem indeterminada',r.origens.indeterminada],
                ['Participação compradora',r.participacao ? (100*r.participacao[0]/r.participacao[1]).toLocaleString('pt-BR')+'%' : 'Sem dados de elegibilidade']]) {
                item(indicadores, rotulo + ' · ' + valor);
            }
        }), indicadores);
    }
    if (!acao) {
        tela.append(elemento('p', 'Não há operações disponíveis para esta função nesta etapa.'));
        return;
    }
    const {itens} = await api(acao);
    if (!itens.length) tela.append(elemento('p', 'Nenhum registro disponível.'));
    for (const r of itens) {
        if (acao === 'solicitacoes') {
            item(tela, r.tipo + ' · ' + r.id).append(formulario('Responder', ['justificativa', 'resposta'],
                d => salvar('responder', {...d, id: r.id})));
        } else if (acao === 'operadores') {
            item(tela, r.papel + ' · ' + r.conta).append(botao('Revogar acesso', () => {
                if (confirm('Revogar o acesso administrativo desta conta?')) return salvar('retirar', {id: r.conta});
            }));
        } else {
            item(tela, [r.instante, r.ator, r.papel, r.acao, r.recurso, r.motivo, r.requisicao].join(' · '));
        }
    }
}
async function atualizar(inicial = false) {
    conta = await api('estado');
    if (inicial && link && !conta.nome) {
        const [, acao, codigo] = link;
        const novo = acao === 'confirmar';
        abrir(novo ? 'Concluir cadastro' : 'Redefinir senha');
        tela.append(formulario(novo ? 'Verificar e criar conta' : 'Redefinir senha', novo ? ['nome', 'nova'] : ['nova'],
            d => salvar(acao, {codigo, nome: d.nome, senha: d.nova}, novo ? 'Sua conta e sua banca estão prontas.' : 'Senha redefinida. Entre com a nova senha.')), botao('Voltar', entrada));
        return;
    }
    if (!conta.nome) return entrada();
    const destino = retornoContaAgrobanc.destino();
    if (destino) { location.replace(destino); return; }
    abrir(conta.nome);
    const icone = elemento('span',conta.nome.trim().slice(0,1).toLocaleUpperCase('pt-BR'),'avatar-conta');
    icone.setAttribute('aria-hidden','true');
    tela.querySelector('h1').before(icone);
    tela.append(elemento('p', conta.email));
    if (conta.bancaPropria) {
        const publicar = elemento('a','Publicar produto','cta');
        publicar.href = 'publicar.php';
        tela.append(publicar);
    }
    if (conta.espaco === 'comprador') {
        const conversas = elemento('a', 'Minhas conversas');
        conversas.href = 'atendimento.php';
        const pedidos = elemento('a','Meus pedidos');
        pedidos.href = 'pedido.php';
        const protocolos = elemento('a','Meus protocolos');
        protocolos.href = 'suporte.php';
        const avisos = elemento('a','Avisos e alertas');
        avisos.href = 'avisos.php';
        tela.append(conversas, ' ', pedidos, ' ', protocolos, ' ', avisos);
    }
    if (conta.espaco !== 'comprador') {
        tela.append(botao('Voltar ao comprador', () => salvar('perfil', {espaco: 'comprador'}, '')));
    }
    if (new URLSearchParams(location.search).get('abrir') === 'fotos' && !conta.banca) {
        tela.append(elemento('p', conta.bancas.length ? 'Escolha sua banca para acessar as fotos.' : 'Solicite sua banca para publicar fotos.'));
    }
    for (const b of conta.bancas) {
        if (conta.banca === b.id) {
            await painelMinhaBanca(b);
        } else {
            tela.append(botao('Minha banca · ' + b.nome, () => salvar('perfil', {espaco: 'vendedor', banca: b.id}, '')));
        }
    }
    tela.append(botao('Sair', () => salvar('sair', {}, 'Sessão encerrada.')));
    if (conta.funcao) {
        await painel(conta.funcao);
    } else if (conta.operador && suporta) {
        secao('Administração').append(formulario('Confirmar com senha e chave', ['senha'], d => chave('administrar', d)));
    }
    const dispositivos = secao('Dispositivos conectados');
    for (const r of conta.dispositivos) {
        const bloco = item(dispositivos, (r.atual ? 'Este dispositivo' : 'Sessão ' + r.id.slice(0, 6)) +
            ' · Última atividade ' + r.visto + ' UTC');
        if (!r.atual) bloco.append(formulario('Encerrar sessão', ['senha'], d => salvar('revogar', {...d, id: r.id})));
    }
    if (conta.chavesAtivas && (conta.operador || conta.chaves.length || new URLSearchParams(location.search).has('seguranca'))) {
        const chaves = secao('Chaves de acesso');
        for (const r of conta.chaves) {
            item(chaves, r.nome + ' · ' + (r.uso ? 'Último uso ' + r.uso + ' UTC' : 'Sem uso') + ' · ' + r.id)
                .append(formulario('Remover chave', ['senha'], d => salvar('remover', {...d, id: r.id})));
        }
        if (conta.chavesAtivas && suporta) {
            chaves.append(elemento('p', 'Use o rosto, a digital ou o PIN do seu aparelho.'),
                formulario('Adicionar chave', ['apelido', 'senha'], d => chave('registrar', d)));
        } else chaves.append(elemento('p', 'Registro de chaves indisponível neste ambiente.'));
    }
    const dados = secao('Dados e solicitações');
    dados.append(formulario('Atualizar nome', ['nome'], d => salvar('nome', d)));
    const f = formulario('Enviar solicitação', ['senha'], d => salvar('solicitar', d, 'Protocolo registrado. Consulte Dados e solicitações.'));
    const tipos = elemento('select');
    tipos.name = 'tipo';
    tipos.setAttribute('aria-label', 'Direito solicitado');
    for (const [valor, nome] of Object.entries({acesso: 'Acesso', correcao: 'Correção', exclusao: 'Exclusão',
        oposicao: 'Oposição', portabilidade: 'Portabilidade', revisao: 'Revisão de decisão'})) tipos.add(new Option(nome, valor));
    f.prepend(tipos);
    dados.append(f);
    for (const r of conta.direitos) item(dados, r.tipo + ' · ' + r.id + ' · ' + (r.resposta || 'Em análise'));
}
function iniciarConta() {
    repetirConta.hidden = true;
    executar(async () => {
        abrir('Minha conta');
        tela.append(elemento('p', 'Consultando sua sessão…'));
        try {
            // Uma página anterior pode carregar conta.js sem incluir rede.js.
            if (typeof jsonAgrobanc !== 'function') {
                await new Promise((resolve, reject) => {
                    const script = elemento('script');
                    script.src = 'rede.js?v=1';
                    script.onload = resolve;
                    script.onerror = () => { script.remove(); reject(new Error('arquivosConta')); };
                    document.head.append(script);
                });
                if (typeof jsonAgrobanc !== 'function') throw new Error('arquivosConta');
            }
            await atualizar(true);
        } catch (erro) {
            if (!conta.nome) abrir('Minha conta');
            repetirConta.hidden = false;
            if (erro.message === 'arquivosConta') {
                informar('Falha ao carregar os arquivos da conta. Tente novamente.', true);
                return;
            }
            throw erro;
        }
    });
}
repetirConta.addEventListener('click', evento => { evento.preventDefault(); iniciarConta(); });
iniciarConta();
window.addEventListener('pageshow', e => { if (e.persisted) location.reload(); });
