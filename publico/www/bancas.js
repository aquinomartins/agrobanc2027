'use strict';

const estadosBanca = {pendente: 'Aguardando aprovação', habilitada: 'Habilitada', suspensa: 'Suspensa'};
const unidades = {g: 'gramas', ml: 'mililitros', un: 'unidades'};
const lt = (lista, rotulo = x => x.nome) => lista.map(x => [x.id, rotulo(x)]);
const moedaBanca = valor => (valor / 100).toLocaleString('pt-BR', {style: 'currency', currency: 'BRL'});

function acaoCatalogo(acao, dados) {
    const chaveEnvio = [...crypto.getRandomValues(new Uint8Array(16))].map(b => b.toString(16).padStart(2, '0')).join('');
    const payload = {...dados, chaveEnvio};
    return api(acao, payload).catch(e => {
        if (!(e instanceof TypeError)) throw e;
        return api(acao, payload);
    });
}

async function salvarCatalogo(acao, dados, mensagem) {
    const resposta = await acaoCatalogo(acao, dados);
    await atualizar();
    informar(mensagem);
    return resposta;
}

function controle(rotulo, nome, opcoes = {}) {
    const label = elemento('label', rotulo);
    const input = elemento(opcoes.lista ? 'select' : 'input');
    input.name = nome;
    input.required = opcoes.opcional !== true;
    if (opcoes.lista) {
        for (const [id, titulo] of opcoes.lista) input.add(new Option(titulo, id));
    } else {
        input.type = opcoes.tipo || 'text';
        if (opcoes.max) input.maxLength = opcoes.max;
        if (opcoes.min !== undefined) input.min = opcoes.min;
        if (input.type === 'number') input.max = 1000000;
        if (nome === 'preco') input.inputMode = 'decimal';
    }
    if (opcoes.valor !== undefined) input.value = opcoes.valor;
    label.append(input);
    return label;
}

function formCatalogo(titulo, campos, callback) {
    const form = elemento('form', '', 'form-catalogo');
    form.method = 'post';
    form.append(...campos, elemento('button', titulo));
    form.onsubmit = e => {
        e.preventDefault();
        const dados = Object.fromEntries(new FormData(form));
        executar(() => callback(dados));
    };
    return form;
}

function fotoPreview(banca, select) {
    const img = elemento('img', '', 'mini-foto');
    img.alt = 'Prévia da foto selecionada';
    img.hidden = true;
    const carregar = botao('Ver prévia da foto', async () => {
        if (!select.value) return;
        const {imagem} = await api('fotoVer', {banca, id: select.value});
        const bytes = Uint8Array.from(atob(imagem), c => c.charCodeAt(0));
        const url = URL.createObjectURL(new Blob([bytes], {type: 'image/webp'}));
        img.onload = img.onerror = () => URL.revokeObjectURL(url);
        img.src = url;
        img.hidden = false;
    });
    const bloco = elemento('div');
    bloco.append(carregar, img);
    return bloco;
}

function galeriaBanca(banca, imagens) {
    const d = secao('Fotos da banca');
    if (new URLSearchParams(location.search).get('abrir') === 'fotos') {
        d.open = true;
        requestAnimationFrame(() => d.scrollIntoView({block:'start'}));
    }
    d.append(elemento('p', 'Adicione fotos pela câmera ou escolha um arquivo. JPEG, PNG ou WebP de até 4 MB. A imagem publicada é redimensionada e perde os metadados.'));
    for (const camera of [true, false]) {
        const input = elemento('input');
        input.type = 'file';
        input.accept = 'image/jpeg,image/png,image/webp';
        input.required = true;
        if (camera) input.setAttribute('capture', 'environment');
        const label = elemento('label', camera ? 'Usar câmera' : 'Escolher arquivo');
        label.append(input);
        const img = elemento('img', '', 'mini-foto');
        img.hidden = true;
        img.alt = 'Prévia da imagem antes do envio';
        input.addEventListener('change', () => {
            const arquivo = input.files[0];
            if (!arquivo || arquivo.size > 4000000) {
                img.hidden = true;
                return;
            }
            const url = URL.createObjectURL(arquivo);
            img.onload = img.onerror = () => URL.revokeObjectURL(url);
            img.src = url;
            img.hidden = false;
        });
        d.append(formCatalogo('Enviar foto', [label, img], async () => {
            const arquivo = input.files[0];
            if (!arquivo || arquivo.size > 4000000) {
                informar('Escolha uma foto de até 4 MB.', true);
                return;
            }
            const bytes = new Uint8Array(await arquivo.arrayBuffer());
            const fatias = [];
            for (let i = 0; i < bytes.length; i += 8192) fatias.push(String.fromCharCode(...bytes.subarray(i, i + 8192)));
            await salvarCatalogo('foto', {banca, arquivo: btoa(fatias.join(''))}, 'Foto enviada. Selecione-a no perfil ou na oferta.');
        }));
    }
    if (imagens.length) {
        const lista = controle('Foto', 'id', {lista: imagens.map(id => [id, 'Foto ' + id.slice(0, 8)])});
        d.append(formCatalogo('Remover foto sem uso', [lista, fotoPreview(banca, lista.querySelector('select'))], d => {
            if (confirm('Remover esta foto da galeria?')) return salvarCatalogo('fotoExcluir', {...d, banca}, 'Foto retirada.');
        }));
    }
}

function localBanca(utc) {
    if (!utc) return '';
    const partes = Object.fromEntries(new Intl.DateTimeFormat('en-GB', {
        timeZone: 'America/Sao_Paulo', year: 'numeric', month: '2-digit', day: '2-digit',
        hour: '2-digit', minute: '2-digit', hourCycle: 'h23'
    }).formatToParts(new Date(utc.replace(' ', 'T').slice(0, 19) + 'Z')).map(p => [p.type, p.value]));
    return partes.year + '-' + partes.month + '-' + partes.day + 'T' + partes.hour + ':' + partes.minute;
}

function formularioOferta(banca, painel, o = null) {
    const {produtos, lotes, imagens, perfil} = painel;
    const fotos = [...new Set([...imagens, o?.capa, o?.segunda].filter(Boolean))];
    const listaFoto = [['', 'Escolher depois'], ...fotos.map(id => [id, 'Foto ' + id.slice(0, 8)])];
    const foto = (rotulo, chave, atual) => controle(rotulo, chave, {lista: listaFoto, valor: atual || '', opcional: true});
    const capa = foto('Capa da oferta', 'capa', o?.capa);
    const campos = [
        controle('Variedade ou tipo', 'variedade', {max: 80, valor: o?.variedade}),
        controle('Apresentação ou embalagem', 'embalagem', {max: 80, valor: o?.embalagem}),
        controle('Açúcar adicionado', 'acucar', {lista: [['nao_aplicavel', 'Não se aplica'], ['nao_informado', 'Não informado'], ['sem', 'Sem açúcar'], ['com', 'Com açúcar']], valor: o?.acucar}),
        controle('Preço por pacote em R$', 'preco', {max: 12, valor: o ? (o.preco / 100).toFixed(2).replace('.', ',') : ''}),
        controle('Mínimo de pacotes', 'minimo', {tipo: 'number', min: 1, valor: o?.minimo || 1}),
        controle('Ponto público de retirada', 'ponto', {max: 200, valor: o?.ponto || perfil.retirada}),
        controle('Prazo do pedido · Brasília', 'limite', {tipo: 'datetime-local', valor: localBanca(o?.limite)}),
        controle('Retirada de · Brasília', 'inicio', {tipo: 'datetime-local', valor: localBanca(o?.inicio)}),
        controle('Retirada até · Brasília', 'fim', {tipo: 'datetime-local', valor: localBanca(o?.fim)}),
        controle('Modalidade', 'modalidade', {lista: [['retirada', 'Retirada'], ['entrega_a_combinar', 'Retirada ou entrega a combinar']], valor: o?.modalidade}),
        controle('Compra direta para retirada', 'compraDireta', {lista: [['0','Desativada'],['1','Habilitada']], valor: o?.compraDireta ? '1' : '0'}),
        controle('Recado ao comprador', 'recado', {max: 240, opcional: true, valor: o?.recado || ''}),
        capa, fotoPreview(banca, capa.querySelector('select')), foto('Segunda foto', 'segunda', o?.segunda)
    ];
    let lote, produto, conteudo, saldo, acucar, categoria, novaCategoria;
    if (o) {
        const daUnidade = painel.categorias.filter(c => c.unidade === o.unidade);
        categoria = controle('Categoria para comparação', 'categoria', {lista: [['','Manter categoria'], ...lt(daUnidade), ['nova','Adicionar categoria']],
            valor: daUnidade.some(c => c.id === o.categoria) ? o.categoria : '', opcional: true});
        novaCategoria = controle('Nome da nova categoria', 'novaCategoria', {max:80});
        const alternar = () => {
            novaCategoria.hidden = categoria.querySelector('select').value !== 'nova';
            novaCategoria.querySelector('input').disabled = novaCategoria.hidden;
        };
        categoria.addEventListener('change',alternar);
        alternar();
        campos.unshift(controle('Nome do produto', 'nomeProduto', {max:120, valor:o.nome}), categoria, novaCategoria);
    } else {
        lote = controle('Lote existente', 'lote', {lista: [['', 'Novo lote'], ...lt(lotes, l => l.nome + ' · ' + l.conteudo + ' ' + l.unidade + ' · ' + l.id.slice(0, 6))], opcional: true});
        produto = controle('Produto de referência', 'produto', {lista: lt(produtos, p => p.nome + ' · ' + unidades[p.unidade])});
        conteudo = controle('Conteúdo por pacote na unidade do produto', 'conteudo', {tipo: 'number', min: 1});
        saldo = controle('Saldo inicial em pacotes', 'saldo', {tipo: 'number', min: 0, valor: 0});
        acucar = campos[2].querySelector('select');
        campos.unshift(lote, produto, conteudo, saldo);
    }
    const form = formCatalogo(o ? 'Salvar alterações' : 'Criar rascunho', campos, d => {
        if (d.novaCategoria !== undefined) d.categoria = '';
        return salvarCatalogo(o ? 'produtoEditar' : 'ofertaNova', {...d, banca, ...(o ? {oferta: o.id, revisao: o.revisao} : {})},
            o ? 'Produto atualizado.' : 'Rascunho criado.');
    });
    if (!o) {
        const atualizarCampos = () => {
            const id = lote.querySelector('select').value;
            for (const label of [produto, conteudo, saldo]) {
                label.hidden = Boolean(id);
                label.querySelector('input,select').disabled = Boolean(id);
            }
            if (!id) {
                const ref = produtos.find(p => p.id === produto.querySelector('select').value);
                if (!ref?.exige_acucar) acucar.value = 'nao_aplicavel';
                else if (acucar.value === 'nao_aplicavel') acucar.value = '';
            }
        };
        lote.addEventListener('change', atualizarCampos);
        produto.addEventListener('change', atualizarCampos);
        atualizarCampos();
    }
    return form;
}

async function painelMinhaBanca(b) {
    const p = await api('bancaPainel', {banca: b.id});
    tela.append(elemento('h2', 'Minha banca · ' + b.nome));
    if (!p.perfil) {
        tela.append(elemento('p', 'O perfil comercial desta banca aguarda regularização.'));
        if (b.papel === 'titular' && conta.regioes.length) {
            tela.append(formCatalogo('Enviar perfil para aprovação', [
                controle('Nome da banca', 'nome', {max: 80, valor: b.nome}),
                controle('Região', 'regiao', {lista: lt(conta.regioes)}),
                controle('Ponto público de retirada', 'ponto', {max: 200})
            ], d => salvarCatalogo('bancaPerfil', {...d, banca: b.id}, 'Perfil da banca salvo.')));
        }
        return;
    }
    tela.append(elemento('p', estadosBanca[p.perfil.estado] + ' · ' + p.perfil.regiao));
    const atendimento = elemento('a', 'Conversas da banca');
    atendimento.href = 'atendimento.php?banca=' + encodeURIComponent(b.id);
    const pedidos = elemento('a','Pedidos da banca');
    pedidos.href = 'pedido.php?banca=' + encodeURIComponent(b.id);
    const protocolos = elemento('a','Protocolos da banca');
    protocolos.href = 'suporte.php?banca=' + encodeURIComponent(b.id);
    const agenda = elemento('a','Agenda, avisos e resultados');
    agenda.href = 'avisos.php?banca=' + encodeURIComponent(b.id);
    tela.append(atendimento, ' ', pedidos, ' ', protocolos, ' ', agenda);
    if (b.papel !== 'titular') {
        for (const o of p.ofertas) tela.append(elemento('p', o.nome + ' · ' + moedaBanca(o.preco) + ' · ' + (o.saldo - o.comprometido) + ' pacotes disponíveis'));
        return;
    }
    secao('Perfil da banca').append(formCatalogo('Atualizar banca', [
        controle('Nome da banca', 'nome', {max: 80, valor: p.perfil.nome}),
        controle('Ponto público de retirada', 'ponto', {max: 200, valor: p.perfil.retirada}),
        controle('Avatar', 'avatar', {lista: [['', 'Sem avatar'], ...p.imagens.map(id => [id, 'Foto ' + id.slice(0, 8)])], opcional: true, valor: p.perfil.avatar || ''})
    ], d => salvarCatalogo('bancaPerfil', {...d, banca: b.id}, 'Perfil atualizado. Confira o status da aprovação.')));
    galeriaBanca(b.id, p.imagens);
    if (p.produtos.length) secao('Criar oferta').append(formularioOferta(b.id, p));
    else tela.append(elemento('p', 'Aguardando cadastro de produtos pela administração.'));
    for (const o of p.ofertas) {
        const d = secao(o.nome + ' · ' + moedaBanca(o.preco) + ' · ' + (o.liberada ? 'Liberada' : 'Pausada ou rascunho'));
        d.append(elemento('p', 'Revisão ' + o.revisao + ' · ' + (o.saldo - o.comprometido) + ' disponíveis · ' + o.comprometido + ' comprometidos'));
        d.append(botao(o.liberada ? 'Pausar oferta' : 'Publicar oferta', () => salvarCatalogo(
            o.liberada ? 'ofertaPausar' : 'ofertaPublicar', {banca: b.id, oferta: o.id, revisao: o.revisao},
            o.liberada ? 'Oferta pausada.' : 'Oferta publicada.')));
        const form = formularioOferta(b.id, p, o);
        form.hidden = true;
        const editar = elemento('button', 'Editar produto', 'alternativa');
        editar.type = 'button';
        editar.setAttribute('aria-expanded','false');
        editar.onclick = () => {
            form.hidden = !form.hidden;
            editar.setAttribute('aria-expanded',String(!form.hidden));
        };
        const excluir = botao('Excluir produto', () => {
            if (confirm('Excluir este produto da feira? Os pedidos existentes continuam na sua conta.')) {
                return salvarCatalogo('produtoExcluir', {banca:b.id, oferta:o.id, revisao:o.revisao}, 'Produto excluído da feira.');
            }
        });
        d.append(editar, excluir, form);
    }
    const produtosDaBanca = new Map(p.lotes.map(lote => [lote.produto,lote]));
    if (produtosDaBanca.size) {
        const categorias = secao('Categorias dos meus produtos');
        for (const lote of produtosDaBanca.values()) {
            const opcoes = p.categorias.filter(c => c.unidade === lote.unidade);
            if (!opcoes.length) continue;
            categorias.append(formCatalogo('Confirmar categoria',[
                controle(lote.nome + (lote.classificacao === 'sugerida' ? ' · Categoria sugerida' : ''),
                    'categoria',{lista:lt(opcoes),valor:lote.categoria})
            ],d => salvarCatalogo('classificarProduto',{...d,banca:b.id,produto:lote.produto},'Categoria atualizada.')));
        }
    }
    for (const l of p.lotes) {
        const estoque = secao('Estoque · ' + l.nome + ' · ' + l.saldo + ' pacotes');
        if (l.ocorrencia) estoque.open = true;
        if (l.ocorrencia) estoque.append(elemento('p','Lote em conferência · ' + l.contado + ' contados · ' + l.comprometido + ' comprometidos.'));
        estoque.append(formCatalogo('Registrar contagem física', [
            controle('Pacotes contados', 'contado', {tipo:'number', min:0, valor:l.contado ?? l.saldo})
        ], d => salvarCatalogo('loteConferir',{...d,banca:b.id,lote:l.id,saldoAtual:l.saldo}, 'Contagem registrada. Consulte a situação do lote.')));
        estoque.append(formCatalogo('Registrar movimento', [
            controle('Tipo', 'tipo', {lista: [['entrada', 'Entrada'], ['perda', 'Perda'], ['venda_externa', 'Venda externa']]}),
            controle('Quantidade em pacotes', 'quantidade', {tipo: 'number', min: 1}),
            controle('Motivo', 'motivo', {max: 160})
        ], d => salvarCatalogo('estoque', {...d, banca: b.id, lote: l.id, saldoAtual: l.saldo}, 'Registro atualizado. Confira a situação do lote.')));
    }
    if (p.movimentos.length) {
        const historico = secao('Movimentos recentes');
        for (const m of p.movimentos) item(historico, [m.nome, m.tipo, m.quantidade + ' pacotes', m.motivo, m.instante + ' UTC'].join(' · '));
    }
}

async function administrarCatalogo() {
    const {regioes, categorias, bancas, produtos} = await api('catalogoAdmin');
    const reg = secao('Regiões');
    reg.append(formCatalogo('Criar região', [controle('Nome da região', 'nome', {max: 100})],
        d => salvarCatalogo('regiao', d, 'Região criada.')));
    for (const r of regioes) {
        item(reg, r.nome + ' · ' + (r.ativa ? 'Ativa' : 'Inativa')).append(botao(r.ativa ? 'Desativar região' : 'Ativar região',
            () => salvarCatalogo('regiaoEstado', {id: r.id, ativa: r.ativa ? 0 : 1}, 'Região atualizada.')));
    }
    const cat = secao('Categorias e produtos');
    cat.append(formCatalogo('Criar categoria', [
        controle('Nome da categoria', 'nome', {max: 80}),
        controle('Unidade e equivalência', 'unidade', {lista: [['g', 'g · 1.000 por kg'], ['ml', 'ml · 1.000 por L'], ['un', 'un. · 12 por dúzia']]}),
        controle('Declaração de açúcar', 'acucar', {lista: [['0', 'Não se aplica'], ['1', 'Obrigatória']]})
    ], d => salvarCatalogo('categoria', d, 'Categoria criada.')));
    if (categorias.length) cat.append(formCatalogo('Criar produto de referência', [
        controle('Categoria', 'categoria', {lista: lt(categorias)}), controle('Nome do produto', 'nome', {max: 120})
    ], d => salvarCatalogo('referencia', d, 'Produto criado.')));
    for (const p of produtos) item(cat, p.nome + ' · ' + p.categoria + ' · ' + unidades[p.unidade]);
    const aprovacoes = secao('Bancas e aprovações');
    for (const b of bancas) {
        const liberar = b.estado !== 'habilitada';
        item(aprovacoes, [b.nome, b.regiao, b.retirada, estadosBanca[b.estado]].join(' · ')).append(
            botao(liberar ? 'Habilitar banca' : 'Suspender banca', () => salvarCatalogo('bancaEstado',
                {id: b.id, estado: liberar ? 'habilitada' : 'suspensa'}, 'Situação da banca atualizada.')));
    }
}
