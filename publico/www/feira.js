'use strict';

const pendencias = new WeakMap();
let geracao = 0;
let leitura;
let filtrando = false;

async function eventoOferta(id, posicao, evento) {
    try {
        await fetch('feira.php', {method:'POST', keepalive:true, headers:{'Content-Type':'application/json'},
            body:JSON.stringify({id,posicao,evento})});
    } catch { /* A navegação independe da coleta. */ }
}

function desatualizada(secao) {
    secao.dataset.vencida = '1';
    const painel = secao.querySelector('aside');
    if (painel) painel.hidden = true;
    secao.querySelectorAll('[data-trocar],[data-salvar]').forEach(b => { b.disabled = true; });
    const link = document.createElement('a');
    link.href = location.href;
    link.textContent = 'Atualizar a feira';
    const estado = secao.querySelector('.estado-par');
    estado.classList.remove('sucesso');
    estado.replaceChildren('As condições desta comparação mudaram. ', link);
    return estado;
}

function organizarConversa(grade, novo = null) {
    if (!grade?.matches('.grade-feira')) return;
    if (novo) {
        const adiante = [...grade.children].find(p => p !== novo && p.dataset.publicada > novo.dataset.publicada);
        const anterior = novo.previousElementSibling;
        const seguinte = novo.nextElementSibling;
        if ((anterior && anterior.dataset.publicada > novo.dataset.publicada)
            || (seguinte && seguinte.dataset.publicada < novo.dataset.publicada)) {
            grade.insertBefore(novo, adiante ?? null);
        }
    }
    let anterior;
    for (const data of grade.querySelectorAll('.dia-feira')) {
        data.hidden = data.dateTime === anterior;
        anterior = data.dateTime;
    }
}

async function trocar(secao, lado) {
    if (filtrando || secao.dataset.vencida) return;
    const cards = [secao.querySelector('[data-posicao="1"]'), secao.querySelector('[data-posicao="2"]')];
    const botao = cards[lado-1].querySelector('[data-trocar]');
    if (!botao || botao.disabled) return;
    const estado = secao.querySelector('.estado-par');
    const pendente = pendencias.get(secao);
    if (pendente?.ocupada) {
        if (pendente.dados.posicao !== lado) pendente.fila = {lado, mantida:cards[2-lado].dataset.oferta};
        return;
    }
    // Após uma resposta perdida a primeira ação sempre reconcilia a mesma solicitação.
    const dados = pendente?.dados ?? {evento:'trocar', chave:crypto.randomUUID().replaceAll('-',''), posicao:lado,
        contexto:secao.dataset.contexto, revisao:Number(secao.dataset.revisao), id:secao.dataset.par, token:secao.dataset.token,
        mantida:cards[2-lado].dataset.oferta, substituida:cards[lado-1].dataset.oferta};
    const operacao = {dados, ocupada:true};
    pendencias.set(secao,operacao);
    const minha = geracao;
    const valido = () => geracao === minha && secao.isConnected && secao.dataset.par === dados.id;
    const alvo = cards[dados.posicao-1];
    const acionador = alvo.querySelector('[data-trocar]');
    const rotulo = acionador.textContent;
    acionador.textContent = '…';
    alvo.setAttribute('aria-busy','true');
    try {
        const resposta = await fetch('feira.php', {method:'POST', headers:{'Content-Type':'application/json'},body:JSON.stringify(dados)});
        if (!valido()) return;
        if ([404,409].includes(resposta.status)) {
            desatualizada(secao).scrollIntoView({block:'nearest'});
            pendencias.delete(secao);
            return;
        }
        if (!resposta.ok) throw Error();
        const {dados:retorno} = await resposta.json();
        if (!valido()) return;
        if (retorno.resultado === 'sem_alternativa') {
            pendencias.delete(secao);
            acionador.hidden = true;
            estado.textContent = '';
            return;
        }
        const fragmento = document.createElement('template');
        fragmento.innerHTML = retorno.html;
        const novo = fragmento.content.firstElementChild;
        if (novo.dataset.contexto !== dados.contexto || novo.dataset.par !== retorno.par.id ||
            Number(novo.dataset.revisao) !== dados.revisao+1 || novo.querySelector('[data-posicao="' + (3-dados.posicao) + '"]').dataset.oferta !== dados.mantida) throw Error();
        const topo = acionador.getBoundingClientRect().top;
        const temFoco = secao.contains(document.activeElement);
        const manterRolagem = topo >= 0 && topo < innerHeight;
        const analise = novo.querySelector('.analise-expansivel');
        if (analise && secao.querySelector('.analise-expansivel[open]')) analise.open = true;
        pararObservacao(secao);
        secao.replaceWith(novo);
        organizarConversa(novo.parentElement, novo);
        const tocado = novo.querySelector('[data-posicao="' + dados.posicao + '"]');
        tocado.classList.add('renovada');
        const retornoTroca = novo.querySelector('.estado-par');
        retornoTroca.classList.add('sucesso');
        retornoTroca.textContent = 'Oferta atualizada.';
        pessoal.pintar();
        observar(novo);
        const foco = tocado.querySelector('[data-trocar]') ?? tocado.querySelector('[data-abrir]');
        if (temFoco) foco.focus({preventScroll:true});
        if (manterRolagem) window.scrollBy(0, foco.getBoundingClientRect().top-topo);
        if (operacao.fila && novo.querySelector('[data-posicao="' + (3-operacao.fila.lado) + '"]').dataset.oferta === operacao.fila.mantida) {
            trocar(novo, operacao.fila.lado);
        }
    } catch {
        if (valido()) {
            estado.classList.remove('sucesso');
            estado.textContent = 'Resposta indisponível. Toque em Trocar para conferir a mesma solicitação.';
            estado.scrollIntoView({block:'nearest'});
        }
    } finally {
        operacao.ocupada = false;
        alvo.removeAttribute('aria-busy');
        acionador.textContent = rotulo;
    }
}

document.addEventListener('click', async e => {
    const resumo = e.target.closest('.analise-expansivel > summary');
    if (resumo) {
        const analise = resumo.parentElement;
        if (!analise.open) requestAnimationFrame(() => {
            if (analise.open) analise.closest('aside').scrollIntoView({block:'nearest'});
        });
        return;
    }
    if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    const linkDireto = e.target.closest('.produto h2 a,.analise-link,[data-banca-abrir]');
    if (linkDireto) {
        navegacaoFeira.gravar(linkDireto.closest('[data-par]'));
        return;
    }
    const b = e.target.closest('[data-trocar],[data-abrir],[data-detalhe-pos],[data-filtro]');
    if (!b) return;
    if (b.hasAttribute('data-filtro')) {
        const campo = b.form.elements.namedItem(b.dataset.filtro);
        campo.closest('details').open = true;
        campo.focus({preventScroll:true});
        campo.scrollIntoView({block:'nearest'});
        return;
    }
    const secao = b.closest('[data-par]');
    const posicao = Number(b.closest('[data-posicao]')?.dataset.posicao ?? b.dataset.detalhePos);
    if (b.hasAttribute('data-trocar')) { trocar(secao,posicao); return; }
    e.preventDefault();
    if (secao?.dataset.vencida) {
        const atualizar = secao.querySelector('.estado-par a');
        atualizar.focus({preventScroll:true});
        atualizar.scrollIntoView({block:'nearest'});
        return;
    }
    if (b.getAttribute('aria-busy') === 'true') return;
    const id = secao?.dataset.par ?? b.closest('[data-detalhe]').dataset.detalhe;
    b.setAttribute('aria-busy','true');
    try {
        const r = await fetch('feira.php?id=' + id,{cache:'no-store'}).catch(() => null);
        if (!b.isConnected || filtrando) return;
        if (r?.status === 409 || r?.status === 404) {
            if (secao) {
                desatualizada(secao).scrollIntoView({block:'nearest'});
            } else location.reload();
            return;
        }
        if (secao) navegacaoFeira.gravar(secao);
        const destino = new URL(b.href);
        if (r?.ok) eventoOferta(id,posicao,'abrir');
        else destino.searchParams.delete('par');
        location.assign(destino);
    } finally {
        b.removeAttribute('aria-busy');
    }
});

function irParaOfertasRecentes(raiz) {
    if (!raiz.querySelector('.grade-feira [data-par], .oferta-entrega')) return false;
    window.scrollTo(0, document.documentElement.scrollHeight);
    return true;
}

async function filtrar(url, historico = true) {
    const minha = ++geracao;
    leitura?.abort();
    leitura = new AbortController();
    filtrando = true;
    const main = document.querySelector('main');
    main.setAttribute('aria-busy','true');
    try {
        const r = await fetch(url, {signal:leitura.signal, cache:'no-store'});
        if (!r.ok) throw Error();
        const tela = new DOMParser().parseFromString(await r.text(),'text/html');
        if (minha !== geracao) return;
        const nova = tela.querySelector('main');
        if (!nova || !nova.querySelector('form.busca')) throw Error();
        pararObservacao(main);
        main.replaceWith(nova);
        organizarConversa(nova.querySelector('.grade-feira'));
        if (historico) {
            history.pushState({feira:true},'',url);
            if (!irParaOfertasRecentes(nova)) window.scrollTo(0, 0);
        }
        document.querySelector('.marca small').textContent = tela.querySelector('.marca small').textContent;
        observar(nova);
        pessoal.pintar();
        const busca = document.querySelector('.busca-fixa input');
        busca.value = tela.querySelector('.busca-fixa input').value;
        document.querySelector('.buscar-feira').value = tela.querySelector('.buscar-feira').value;
    } catch {
        if (minha !== geracao) return;
        const a = document.createElement('a');
        a.href = url;
        a.textContent = 'Tentar novamente com estes filtros';
        const estado = document.querySelector('#estado-feira');
        estado.replaceChildren('Não foi possível atualizar a feira. ',a);
        estado.scrollIntoView({block:'nearest'});
        // Uma gravação pendente pode ter chegado ao servidor durante a busca.
        main.querySelectorAll('[data-par]').forEach(s => { if (pendencias.has(s)) desatualizada(s); });
    } finally {
        if (minha === geracao) {
            filtrando = false;
            main.removeAttribute('aria-busy');
        }
    }
}
document.addEventListener('submit', e => {
    if (!e.target.matches('.busca')) return;
    e.preventDefault();
    const {quantidade, unidade, precoMax} = e.target.elements;
    if (quantidade.value && !unidade.value) {
        unidade.required = true;
        unidade.reportValidity();
        return;
    }
    const limite = precoMax.value.trim();
    if (limite && (!/^\d{1,7}([,.]\d{1,2})?$/.test(limite) || Number(limite.replace(',','.')) === 0)) {
        precoMax.setCustomValidity('Informe um preço maior que zero, com até duas casas decimais.');
        precoMax.reportValidity();
        return;
    }
    const url = new URL(e.target.action);
    const dados = new FormData(e.target);
    dados.set('ordem', e.submitter?.name === 'ordem' ? e.submitter.value : dados.get('ordemBase'));
    dados.set('categoria', e.submitter?.name === 'categoria' ? e.submitter.value : dados.get('categoriaBase'));
    dados.delete('ordemBase');
    dados.delete('categoriaBase');
    url.search = new URLSearchParams(dados);
    filtrar(url);
});
document.addEventListener('input', e => {
    if (!e.target.form?.matches('.busca')) return;
    if (e.target.name === 'quantidade') e.target.form.elements.unidade.required = !!e.target.value;
    if (e.target.name === 'precoMax') e.target.setCustomValidity('');
});
document.addEventListener('invalid', e => {
    const painel = e.target.closest('.busca details');
    if (painel) {
        painel.open = true;
        e.target.scrollIntoView({block:'nearest'});
    }
}, true);
window.addEventListener('popstate', () => {
    if (document.querySelector('form.busca')) filtrar(location.href,false);
});
window.addEventListener('pageshow', e => {
    if (e.persisted) location.reload();
});

const vistos = new WeakSet();
const tempos = new Map();
const observador = 'IntersectionObserver' in window ? new IntersectionObserver(eventos => {
    for (const e of eventos) {
        const card = e.target;
        clearTimeout(tempos.get(card));
        tempos.delete(card);
        if (document.hidden || e.intersectionRatio < .5 || vistos.has(card)) continue;
        tempos.set(card,setTimeout(() => {
            tempos.delete(card);
            if (document.hidden || !card.isConnected) return;
            vistos.add(card);
            observador.unobserve(card);
            eventoOferta(card.closest('[data-par]').dataset.par, Number(card.dataset.posicao),'visivel');
        },650));
    }
}, {threshold:.5}) : null;
function pararObservacao(raiz) {
    raiz.querySelectorAll('[data-posicao]').forEach(c => {
        clearTimeout(tempos.get(c)); tempos.delete(c); observador?.unobserve(c);
    });
}
function observar(raiz) {
    raiz.querySelectorAll('[data-posicao]').forEach(c => { if (!vistos.has(c)) observador?.observe(c); });
}
document.addEventListener('visibilitychange', () => {
    pararObservacao(document);
    if (!document.hidden) observar(document);
});
organizarConversa(document.querySelector('.grade-feira'));
if (!location.hash && performance.getEntriesByType('navigation')[0]?.type === 'navigate') {
    irParaOfertasRecentes(document);
}
observar(document);
