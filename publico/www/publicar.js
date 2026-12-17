'use strict';

const formulario = document.querySelector('#publicacao');
const estado = document.querySelector('#estado-publicacao');
const entrar = document.querySelector('#entrar-publicacao');
const previa = document.querySelector('#previa-publicacao');
const enviar = formulario.querySelector('button');
const campos = formulario.elements;
let csrf = '';
let fotoURL;
let arquivo;
let conteudoAnterior;
let chave;

const erros = {
    sessao:'Entre para publicar na sua banca.',
    csrf:'Sua sessão mudou. Entre novamente para publicar.',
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
    indisponivel:'A publicação está indisponível no servidor. Tente novamente com os mesmos dados.',
    TimeoutError:'O servidor demorou para responder. Tente novamente com os mesmos dados.'
};

async function api(acao, dados = {}) {
    const resposta = await fetch(acao === 'publicarProduto' ? 'acesso.php?foto=1'
        : acao ? 'acesso.php' : 'acesso.php?atendimento=1',acao ? {
        method:'POST',headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
        body:JSON.stringify({acao,...dados}),signal:AbortSignal.timeout(20000)
    } : {cache:'no-store',signal:AbortSignal.timeout(12000)});
    const json = await resposta.json().catch(() => null);
    csrf = json?.csrf || csrf;
    if (!resposta.ok || !json?.dados) {
        const erro = new Error(json?.erro || 'resposta');
        erro.status = resposta.status;
        erro.ref = json?.ref || resposta.headers.get('X-Request-Id');
        throw erro;
    }
    return json.dados;
}

function informar(erro) {
    const mensagem = Object.hasOwn(erros,erro.message) ? erros[erro.message]
        : erro.status === 413 ? 'A hospedagem recusou o tamanho do envio. Escolha uma foto menor.'
        : erro.status >= 400 ? `O servidor recusou o envio (HTTP ${erro.status}). Tente novamente com os mesmos dados.`
        : 'Resposta indisponível. Tente novamente com os mesmos dados.';
    const referencia = erro.status >= 500 && /^[a-f0-9]{24}$/.test(erro.ref) ? ` Referência ${erro.ref}.` : '';
    estado.textContent = mensagem + referencia;
    entrar.hidden = !['sessao','csrf'].includes(erro.message);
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

function lerFoto(foto) {
    if (!foto || foto.size < 1 || foto.size > 4000000) return Promise.reject(new Error('imagem'));
    return new Promise((resolve,reject) => {
        const leitor = new FileReader();
        leitor.onload = () => resolve(leitor.result.split(',')[1]);
        leitor.onerror = () => reject(new Error('imagem'));
        leitor.readAsDataURL(foto);
    });
}

entrar.addEventListener('click', () => sessionStorage.setItem('agrobanc-retorno',location.href));
for (const entrada of [campos.camera,campos.foto]) {
    entrada.addEventListener('change', () => {
        const foto = entrada.files[0];
        if (!foto) return;
        const outra = entrada === campos.camera ? campos.foto : campos.camera;
        outra.value = '';
        if (fotoURL) URL.revokeObjectURL(fotoURL);
        previa.hidden = foto.size > 4000000;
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
    estado.textContent = 'Publicando…';
    try {
        const {foto,camera,venda,...dados} = Object.fromEntries(new FormData(formulario));
        const base64 = await lerFoto(camera.size ? camera : foto);
        const texto = JSON.stringify([dados,venda]);
        if (texto !== conteudoAnterior || base64 !== arquivo) chave = crypto.randomUUID().replaceAll('-','');
        conteudoAnterior = texto;
        arquivo = base64;
        const oferta = await api('publicarProduto',{
            ...dados,limite:dados.inicio,modalidade:'retirada',compraDireta:venda === 'on' ? '1' : '0',
            arquivo,chaveEnvio:chave
        });
        formulario.hidden = true;
        estado.tabIndex = -1;
        estado.focus();
        estado.textContent = 'Oferta publicada.';
        const destino = 'loja.php?' + new URLSearchParams({id:oferta.banca,oferta:oferta.id}) + '#oferta-' + oferta.id;
        document.querySelector('#resultado-publicacao').replaceChildren(link('Ver oferta na banca',destino),link('Publicar outro produto','publicar.php'));
    } catch (erro) { informar(erro); }
    finally { enviar.disabled = false; }
});

(async () => {
    try {
        if (!(await api()).autenticada) throw new Error('sessao');
        const dados = await api('dadosPublicacao');
        document.querySelector('#nome-banca').textContent = dados.perfil.nome;
        if (dados.perfil.estado !== 'habilitada') throw new Error('condicoes');
        campos.ponto.value = dados.perfil.retirada;
        if (dados.perfil.localidade !== 'Região a definir') campos.localidade.value = dados.perfil.localidade;
        const amanha = diaDeBrasilia(new Date(Date.now()+86400000));
        campos.inicio.value = amanha + 'T10:00';
        campos.fim.value = amanha + 'T12:00';
        const mostrarCategorias = () => {
            campos.categoria.replaceChildren(new Option('Sugerir automaticamente',''));
            for (const c of dados.categorias.filter(c=>c.unidade===campos.unidade.value)) {
                campos.categoria.append(new Option(c.nome,c.id));
            }
        };
        campos.unidade.addEventListener('change',mostrarCategorias);
        mostrarCategorias();
        estado.textContent = '';
        formulario.hidden = false;
    } catch (erro) { informar(erro); }
})();
