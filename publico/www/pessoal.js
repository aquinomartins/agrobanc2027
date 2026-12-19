'use strict';

const pessoal = (() => {
    let preferencia = 'unitario';
    try { preferencia = localStorage.getItem('agrobanc-estatistica') || preferencia; } catch { /* Preferência nesta tela. */ }
    try {
        if (sessionStorage.getItem('agrobanc-destino') === location.href) {
            history.replaceState({...history.state, veioDaFeira:true}, '');
            sessionStorage.removeItem('agrobanc-destino');
        }
    } catch { /* Os links e favoritos continuam disponíveis. */ }
    let colecao = null;
    let csrf = '';
    let consulta;
    let gravando = false;
    let falhaColecao;
    let prazoAviso;
    const avisoFavorito = document.createElement('div');
    avisoFavorito.className = 'aviso-favorito';
    avisoFavorito.hidden = true;
    const mensagemFavorito = document.createElement('span');
    mensagemFavorito.setAttribute('role','status');
    avisoFavorito.append(mensagemFavorito);
    document.body.append(avisoFavorito);
    function aviso(texto, visivel = false) {
        const estado = document.querySelector('#estado-feira');
        estado.textContent = texto;
        if (visivel) estado.scrollIntoView({block:'nearest'});
        return estado;
    }
    function metrica(valor) {
        document.querySelectorAll('[data-metrica]').forEach(n => { n.hidden = n.dataset.metrica !== valor; });
        const select = document.querySelector('[data-estatistica]');
        if (select) select.value = valor;
    }
    function pintar() {
        const favoritos = colecao?.favoritos || [];
        const bancas = colecao?.bancas || [];
        for (const b of document.querySelectorAll('[data-salvar], [data-seguir]')) {
            const salvar = b.hasAttribute('data-salvar');
            const marcado = salvar ? favoritos.some(o => o.id === b.dataset.salvar) : bancas.some(o => o.id === b.dataset.seguir);
            b.setAttribute('aria-pressed', String(marcado));
            if (!b.querySelector('.acao-favorito')) {
                b.textContent = salvar ? (marcado ? 'Salvo' : 'Salvar') : (marcado ? 'Deixar de acompanhar' : 'Acompanhar banca');
            }
            if (salvar) b.setAttribute('aria-label', (marcado ? 'Remover dos favoritos' : 'Salvar oferta') +
                (b.closest('article')?.querySelector('.dados span') ? ' · ' + b.closest('article').querySelector('.dados span').textContent.trim() : ''));
        }
        metrica(colecao?.estatistica || preferencia);
        const area = document.querySelector('[data-colecao]');
        if (!area) return;
        area.replaceChildren();
        if (colecao === null) {
            area.textContent = falhaColecao ? (avisoRedeAgrobanc(falhaColecao) || 'Favoritos indisponíveis.') + ' ' : 'Carregando favoritos…';
            if (falhaColecao) {
                const tentar = document.createElement('button');
                tentar.type = 'button';
                tentar.textContent = 'Tentar novamente';
                tentar.addEventListener('click', carregar, {once:true});
                area.append(tentar);
            }
            return;
        }
        if (!colecao.autenticada) { area.append(entrar()); return; }
        for (const [titulo, itens, ofertas] of [['Ofertas salvas', favoritos, true], ['Bancas acompanhadas', bancas, false]]) {
            const h = document.createElement('h3');
            h.textContent = titulo;
            const ul = document.createElement('ul');
            area.append(h, ul);
            if (!itens.length) ul.textContent = ofertas ? 'Nenhuma oferta salva.' : 'Nenhuma banca acompanhada.';
            for (const item of itens) {
                const li = document.createElement('li');
                const link = document.createElement(ofertas && !item.disponivel ? 'span' : 'a');
                link.textContent = ofertas ? item.nome + ' · ' + item.vendedor + (!item.disponivel ? ' · Indisponível' : item.revisada ? ' · Oferta revisada' : '') : item.nome;
                if (link.tagName === 'A') link.href = ofertas ? 'loja.php?id=' + item.banca + '&oferta=' + item.id + '#oferta-' + item.id : 'loja.php?id=' + item.id;
                const b = document.createElement('button');
                b.dataset[ofertas ? 'salvar' : 'seguir'] = item.id;
                b.setAttribute('aria-pressed','true');
                b.textContent = ofertas ? 'Remover' : 'Deixar de acompanhar';
                li.append(link, ' ', b);
                ul.append(li);
            }
        }
    }
    function entrar() {
        const link = document.createElement('a');
        link.href = retornoContaAgrobanc.entrada();
        link.textContent = 'Entrar para acessar meus favoritos e bancas';
        return link;
    }
    function pedirEntrada() {
        const estado = aviso('');
        const link = entrar();
        estado.append(link);
        link.focus({preventScroll:true});
        estado.scrollIntoView({block:'nearest'});
    }
    function informarFavorito(texto, botao, {pedirLogin = false, temporario = false} = {}) {
        clearTimeout(prazoAviso);
        avisoFavorito.hidden = false;
        mensagemFavorito.textContent = texto;
        avisoFavorito.replaceChildren(mensagemFavorito);
        const fechar = document.createElement('button');
        fechar.type = 'button';
        fechar.textContent = 'Fechar';
        fechar.addEventListener('click', () => {
            avisoFavorito.hidden = true;
            if (botao?.isConnected) botao.focus({preventScroll:true});
        });
        avisoFavorito.append(fechar);
        if (pedirLogin) {
            const destino = new URL(location.href);
            if (botao && botao.closest('article')?.id === 'oferta-' + botao.dataset.salvar) {
                destino.hash = 'oferta-' + botao.dataset.salvar;
            }
            const link = document.createElement('a');
            link.textContent = 'Entrar';
            link.href = retornoContaAgrobanc.entrada(destino);
            avisoFavorito.insertBefore(link, fechar);
            link.focus({preventScroll:true});
        }
        if (temporario) prazoAviso = setTimeout(() => {
            if (!avisoFavorito.contains(document.activeElement)) avisoFavorito.hidden = true;
        }, 3500);
    }
    async function consultarColecao() {
        try {
            const {resposta, json} = await jsonAgrobanc('acesso.php?feira=1', {cache:'no-store'});
            if (!resposta.ok || typeof json?.dados?.autenticada !== 'boolean') throw erroAgrobanc(resposta, json);
            csrf = json.csrf;
            colecao = json.dados;
            falhaColecao = null;
        } catch (erro) {
            colecao = null;
            falhaColecao = erro;
        }
        pintar();
    }
    function carregar() {
        if (!consulta) consulta = consultarColecao().finally(() => { consulta = null; });
        return consulta;
    }
    async function alterar(acao,dados,botao = null) {
        if (gravando) return;
        gravando = true;
        const favorito = acao === 'favorito';
        const autenticar = () => favorito ? informarFavorito('Entre para salvar ofertas.', botao, {pedirLogin:true}) : pedirEntrada();
        if (favorito) botao?.setAttribute('aria-busy','true');
        try {
            if (!colecao || consulta) await carregar();
            if (!colecao) throw falhaColecao;
            if (!colecao.autenticada) {
                if (acao === 'estatistica') {
                    preferencia = dados.valor;
                    try { localStorage.setItem('agrobanc-estatistica',preferencia); } catch { /* Preferência nesta tela. */ }
                    metrica(preferencia);
                    return;
                }
                autenticar();
                return;
            }
            const {resposta, json} = await jsonAgrobanc('acesso.php', {method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf},
                body:JSON.stringify({acao,...dados})});
            if (!resposta.ok || !json?.dados) {
                await carregar();
                if (colecao?.autenticada === false) { autenticar(); return; }
                throw erroAgrobanc(resposta,json);
            }
            colecao = json.dados;
            csrf = json.csrf;
            pintar();
            if (favorito) informarFavorito(dados.ativo ? 'Oferta salva.' : 'Oferta removida dos favoritos.', botao, {temporario:true});
            else aviso(acao === 'estatistica' ? 'Preferência salva.' : 'Bancas acompanhadas atualizadas.');
        } catch (e) {
            pintar();
            const mensagem = e.message === 'alterado' ? 'A oferta mudou. Atualize a feira.' : e.message === 'colecaoCheia' ?
                'Sua coleção chegou a 200 itens. Remova um para continuar.' : avisoRedeAgrobanc(e) || 'Confira sua conexão e tente novamente.';
            if (favorito) informarFavorito(mensagem, botao);
            else aviso(mensagem, true);
        } finally {
            if (favorito) botao?.removeAttribute('aria-busy');
            gravando = false;
        }
    }
    document.addEventListener('click', e => {
        const menu = document.querySelector('.topo-feira .menu[open]');
        if (menu && !menu.contains(e.target)) menu.open = false;
        const link = e.target.closest('a[href]');
        if (link && !link.hasAttribute('data-voltar') && link.origin === location.origin) {
            try { sessionStorage.setItem('agrobanc-destino', link.href); } catch { /* Navegação nativa. */ }
        }
        const b = e.target.closest('[data-salvar], [data-seguir], [data-painel], [data-voltar]');
        if (!b) return;
        if (b.hasAttribute('data-voltar')) {
            if (history.state?.veioDaFeira && history.length > 1) {
                e.preventDefault(); history.back();
            }
        } else if (b.hasAttribute('data-painel')) {
            const painel = document.querySelector('#favoritos');
            if (painel) {
                e.preventDefault();
                b.closest('details').open = false;
                painel.open = true;
                painel.querySelector('summary').focus({preventScroll:true});
                painel.scrollIntoView({block:'start'});
            }
        } else {
            const salvar = b.hasAttribute('data-salvar');
            alterar(salvar ? 'favorito' : 'seguir', {id:salvar ? b.dataset.salvar : b.dataset.seguir,
                revisao:Number(b.dataset.versao) || null, ativo:b.getAttribute('aria-pressed') !== 'true'}, b);
        }
    });
    document.addEventListener('keydown', e => {
        if (e.key !== 'Escape') return;
        const menu = document.querySelector('.topo-feira .menu[open]');
        if (!menu) return;
        menu.open = false;
        menu.querySelector('summary').focus();
    });
    document.addEventListener('toggle', e => {
        if (e.target.id === 'favoritos' && e.target.open && !gravando) carregar();
    }, true);
    document.addEventListener('change', e => {
        if (e.target.matches('[data-estatistica]')) alterar('estatistica',{valor:e.target.value});
    });
    document.addEventListener('error', e => {
        const imagem = e.target;
        if (imagem.matches?.('.miniatura img,.loja-fotos img')) {
            const legenda = document.createElement('span');
            legenda.textContent = 'Foto indisponível';
            imagem.replaceWith(legenda);
        }
    }, true);
    if (location.hash === '#favoritos' && document.querySelector('#favoritos')) document.querySelector('#favoritos').open = true;
    window.addEventListener('pageshow', carregar);
    return {pintar};
})();
