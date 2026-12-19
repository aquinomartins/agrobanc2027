'use strict';

const formulario = document.querySelector('#publicacao');
const estado = document.querySelector('#estado-publicacao');
const entrar = document.querySelector('#entrar-publicacao');
const repetirPublicacao = document.querySelector('#repetir-publicacao') || link('Tentar novamente','');
if (!repetirPublicacao.isConnected) {
    repetirPublicacao.id = 'repetir-publicacao';
    entrar.after(repetirPublicacao);
}
const previa = document.querySelector('#previa-publicacao');
const enviar = formulario.querySelector('button');
const campos = formulario.elements;
const limiteOriginal = 4000000;
const limiteFoto = 360000;
const limiteFotoReduzida = 40000;
let csrf = '';
let fotoURL;
let envio;

const erros = {
    sessao:'Entre para publicar na sua banca.',
    csrf:'Sua sessão mudou. Entre novamente para publicar.',
    categoriaUnidade:'Escolha uma categoria com a mesma unidade do produto ou use outro nome na nova categoria.',
    negado:'A publicação está indisponível para esta conta.',
    condicoes:'Confira o estoque, o prazo e a situação da banca.',
    datas:'Confira a janela de retirada e escolha um horário futuro.',
    imagem:'Escolha uma foto JPEG, PNG ou WebP de até 4 MB.',
    imagemIndisponivel:'O servidor precisa do recurso de imagem WebP.',
    limiteImagens:'Sua banca atingiu o limite de fotos.',
    formato:'O servidor não aceitou o formato do envio. Tente novamente com os mesmos dados.',
    campos:'Confira os campos da oferta.',
    alterado:'A oferta mudou. Atualize a página para continuar.',
    limite:'Aguarde alguns minutos para publicar novamente.',
    publicacaoPermissoes:'A publicação está bloqueada pelas permissões do banco de dados. Informe a referência ao responsável pela instalação.',
    publicacaoBanco:'A estrutura do banco de dados precisa ser conferida. Informe a referência ao responsável pela instalação.',
    arquivosPublicacao:'Falha ao carregar os arquivos de publicação. Tente novamente.',
    indisponivel:'A publicação está indisponível no servidor. Tente novamente com os mesmos dados.',
    TimeoutError:'O servidor demorou para responder. Tente novamente com os mesmos dados.'
};

async function api(acao, dados = {}) {
    const {resposta, json} = await jsonAgrobanc(acao === 'publicarProduto' ? 'acesso.php?foto=1'
        : acao ? 'acesso.php' : 'acesso.php?atendimento=1',acao ? {
        method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...dados})
    } : {cache:'no-store'}, acao === 'publicarProduto' ? 20000 : 12000);
    csrf = json?.csrf || csrf;
    if (!resposta.ok || !json?.dados) {
        throw erroAgrobanc(resposta,json);
    }
    return json.dados;
}

function informar(erro) {
    const mensagem = erro.status === 413 ? 'A hospedagem recusou o tamanho do envio. Escolha uma foto menor.'
        : Object.prototype.hasOwnProperty.call(erros,erro.message) ? erros[erro.message]
        : erro.status >= 400 ? avisoRedeAgrobanc(erro) || `O servidor recusou o envio (HTTP ${erro.status}). Tente novamente com os mesmos dados.`
        : 'Resposta indisponível. Tente novamente com os mesmos dados.';
    const referencia = erro.status >= 500 && erro.ref && !mensagem.includes(erro.ref) ? ` Referência ${erro.ref}.` : '';
    estado.textContent = mensagem + referencia;
    entrar.hidden = !['sessao','csrf'].includes(erro.message);
    if (!entrar.hidden) entrar.href = retornoContaAgrobanc.entrada();
}

function link(texto, url) {
    const a = document.createElement('a');
    a.textContent = texto;
    a.href = url;
    return a;
}

function diaDeBrasilia(instante) {
    return new Intl.DateTimeFormat('sv-SE',{timeZone:'America/Sao_Paulo'}).format(instante);
}

function preencherReferencia() {
    const consulta = new URLSearchParams(location.search);
    const produto = consulta.get('produto')?.trim();
    const unidade = consulta.get('unidade');
    const variedade = consulta.get('variedade')?.trim();
    const regiao = consulta.get('regiao')?.trim();
    if (!produto || produto.length > campos.nomeProduto.maxLength || !['g','ml','un'].includes(unidade)
        || !variedade || variedade.length > campos.variedade.maxLength || !regiao || regiao.length > campos.localidade.maxLength) return;
    campos.nomeProduto.value = produto;
    campos.unidade.value = unidade;
    campos.variedade.value = variedade;
    const aviso = document.querySelector('#referencia-publicacao');
    if (aviso) {
        aviso.textContent = `A oferta de referência tem retirada em ${regiao}. Confira a região da sua retirada.`;
        aviso.hidden = false;
    }
    return consulta.get('categoria');
}

async function compactarFoto(foto, limite) {
    if (foto.size <= limite) return foto;
    const url = URL.createObjectURL(foto);
    const imagem = new Image();
    try {
        await new Promise((resolve, reject) => {
            imagem.onload = resolve;
            imagem.onerror = () => reject(new Error('imagem'));
            imagem.src = url;
        });
        const canvas = document.createElement('canvas');
        const contexto = canvas.getContext('2d');
        let escala = Math.min(1,1280/Math.max(imagem.width,imagem.height));
        let tipo = 'image/webp';
        for (let tentativa = 0; tentativa < 6; tentativa++) {
            canvas.width = Math.max(1,Math.round(imagem.width*escala));
            canvas.height = Math.max(1,Math.round(imagem.height*escala));
            contexto.drawImage(imagem,0,0,canvas.width,canvas.height);
            let reduzida = await new Promise(resolve => canvas.toBlob(resolve,tipo,0.82));
            if (tipo === 'image/webp' && reduzida?.type !== tipo) {
                tipo = 'image/jpeg';
                reduzida = await new Promise(resolve => canvas.toBlob(resolve,tipo,0.82));
            }
            if (!reduzida?.size) break;
            if (reduzida.size <= limite) return reduzida;
            escala *= Math.min(0.85,Math.sqrt(limite/reduzida.size)*0.93);
        }
        throw new Error('imagem');
    } finally {
        URL.revokeObjectURL(url);
    }
}

function lerFoto(foto) {
    return new Promise((resolve,reject) => {
        const leitor = new FileReader();
        leitor.onload = () => resolve(leitor.result.split(',')[1]);
        leitor.onerror = () => reject(new Error('imagem'));
        leitor.readAsDataURL(foto);
    });
}

for (const entrada of [campos.camera,campos.foto]) {
    entrada.addEventListener('change', () => {
        const foto = entrada.files[0];
        if (!foto) return;
        const outra = entrada === campos.camera ? campos.foto : campos.camera;
        outra.value = '';
        if (fotoURL) URL.revokeObjectURL(fotoURL);
        previa.hidden = foto.size > limiteOriginal;
        if (!previa.hidden) {
            fotoURL = URL.createObjectURL(foto);
            previa.src = fotoURL;
        }
    });
}

formulario.addEventListener('submit', async evento => {
    evento.preventDefault();
    if (enviar.disabled) return;
    enviar.disabled = true;
    estado.textContent = 'Preparando foto…';
    try {
        const {venda,...dados} = Object.fromEntries(new FormData(formulario));
        delete dados.foto;
        delete dados.camera;
        if (dados.novaCategoria !== undefined) dados.categoria = '';
        const foto = campos.camera.files[0] || campos.foto.files[0];
        if (!foto?.size || foto.size > limiteOriginal) throw new Error('imagem');
        const texto = JSON.stringify([dados,venda]);
        if (envio?.foto !== foto || envio.texto !== texto) {
            envio = {foto,texto,compactada:await compactarFoto(foto,limiteFoto),chave:chaveAcaoAgrobanc()};
        }
        const publicar = async () => api('publicarProduto',{
            ...dados,limite:dados.inicio,modalidade:'retirada',compraDireta:venda === 'on' ? '1' : '0',
            arquivo:await lerFoto(envio.compactada),chaveEnvio:envio.chave
        });
        estado.textContent = 'Publicando…';
        let oferta;
        try {
            oferta = await publicar();
        } catch (erro) {
            if (erro.status !== 413 || envio.compactada.size <= limiteFotoReduzida) throw erro;
            estado.textContent = 'Enviando uma foto menor…';
            envio.compactada = await compactarFoto(foto,limiteFotoReduzida);
            oferta = await publicar();
        }
        formulario.hidden = true;
        estado.tabIndex = -1;
        estado.focus();
        estado.textContent = 'Oferta publicada.';
        const destino = 'loja.php?' + new URLSearchParams({id:oferta.banca,oferta:oferta.id}) + '#oferta-' + oferta.id;
        document.querySelector('#resultado-publicacao').replaceChildren(link('Ver oferta na banca',destino),link('Publicar outro produto','publicar.php'));
    } catch (erro) { informar(erro); }
    finally { enviar.disabled = false; }
});

async function carregarPublicacao() {
    repetirPublicacao.hidden = true;
    entrar.hidden = true;
    estado.textContent = 'Consultando sua banca…';
    try {
        // Uma página anterior pode carregar publicar.js sem incluir rede.js.
        if (typeof jsonAgrobanc !== 'function') {
            await new Promise((resolve, reject) => {
                const script = document.createElement('script');
                script.src = 'rede.js?v=1';
                script.onload = resolve;
                script.onerror = () => {
                    script.remove();
                    reject(new Error('arquivosPublicacao'));
                };
                document.head.append(script);
            });
            if (typeof jsonAgrobanc !== 'function') throw new Error('arquivosPublicacao');
        }
        if (!(await api()).autenticada) throw new Error('sessao');
        const dados = await api('dadosPublicacao');
        document.querySelector('#nome-banca').textContent = dados.perfil.nome;
        if (dados.perfil.estado !== 'habilitada') throw new Error('condicoes');
        campos.ponto.value = dados.perfil.retirada;
        if (dados.perfil.localidade !== 'Região a definir') campos.localidade.value = dados.perfil.localidade;
        const categoriaReferencia = preencherReferencia();
        const amanha = diaDeBrasilia(new Date(Date.now()+86400000));
        campos.inicio.value = amanha + 'T10:00';
        campos.fim.value = amanha + 'T12:00';
        const novaCategoria = document.querySelector('#nova-categoria-publicacao');
        const alternarCategoria = () => {
            if (!novaCategoria) return;
            const nova = campos.categoria.value === 'nova';
            novaCategoria.hidden = !nova;
            campos.novaCategoria.disabled = !nova;
            campos.novaCategoria.required = nova;
        };
        const mostrarCategorias = () => {
            campos.categoria.replaceChildren(new Option('Sugerir automaticamente',''));
            for (const c of dados.categorias.filter(c=>c.unidade===campos.unidade.value)) {
                campos.categoria.append(new Option(c.nome,c.id));
            }
            if (novaCategoria) campos.categoria.append(new Option('Adicionar categoria','nova'));
            alternarCategoria();
        };
        campos.unidade.onchange = mostrarCategorias;
        campos.categoria.onchange = alternarCategoria;
        mostrarCategorias();
        if (Array.from(campos.categoria.options).some(c => c.value === categoriaReferencia)) {
            campos.categoria.value = categoriaReferencia;
        }
        estado.textContent = '';
        formulario.hidden = false;
    } catch (erro) {
        informar(erro);
        repetirPublicacao.hidden = !entrar.hidden;
    }
}
repetirPublicacao.addEventListener('click', evento => { evento.preventDefault(); carregarPublicacao(); });
carregarPublicacao();
