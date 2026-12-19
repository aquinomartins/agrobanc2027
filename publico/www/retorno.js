'use strict';

const navegacaoFeira = (() => {
    const chave = 'agrobanc-navegacao-feira';
    const voltar = 'agrobanc-voltar-feira';
    function ler() {
        try {
            const estado = JSON.parse(sessionStorage.getItem(chave) || sessionStorage.getItem('agrobanc-demo-navegacao-feira'));
            if (!estado || Date.now() - estado.instante > 30 * 60 * 1000) return null;
            const url = new URL(estado.url);
            if (url.origin !== location.origin || !['', 'index.php'].includes(url.pathname.split('/').pop())
                || url.searchParams.has('comparar')) return null;
            return estado;
        } catch { return null; }
    }
    function gravar(secao) {
        if (!document.querySelector('form.busca')) return;
        const ofertas = [...secao.querySelectorAll('article[data-oferta]')].map(a => ({
            id:a.dataset.oferta, versao:a.dataset.versao, preco:a.dataset.preco
        }));
        try {
            sessionStorage.setItem(chave, JSON.stringify({
                url:location.href, instante:Date.now(), y:window.scrollY,
                conjunto:secao.dataset.contexto, ofertas, topo:secao.getBoundingClientRect().top
            }));
        } catch { /* O navegador continua com o histórico normal. */ }
    }
    function adaptar() {
        const estado = ler();
        if (!estado) return;
        for (const a of document.querySelectorAll('[data-retomar-feira]')) {
            a.href = estado.url;
        }
    }
    function retomar() {
        const estado = ler();
        if (!estado || estado.url !== location.href || !document.querySelector('form.busca')) return;
        const explicitamente = sessionStorage.getItem(voltar) === estado.url;
        if (!explicitamente && performance.getEntriesByType('navigation')[0]?.type !== 'back_forward') return;
        sessionStorage.removeItem(voltar);
        const secao = [...document.querySelectorAll('[data-par]')].find(s => s.dataset.contexto === estado.conjunto);
        const atuais = [...(secao?.querySelectorAll('article[data-oferta]') ?? [])];
        const alterouPreco = estado.ofertas.some(o => atuais.some(a => a.dataset.oferta === o.id && o.preco !== a.dataset.preco));
        const mudou = estado.ofertas.length !== atuais.length ||
            estado.ofertas.some((o,i) => o.id !== atuais[i]?.dataset.oferta || o.versao !== atuais[i]?.dataset.versao);
        if (alterouPreco || mudou) {
            document.querySelector('#estado-feira').textContent = alterouPreco ?
                'O preço mudou. Confira os valores atuais antes de comprar.' :
                'As condições da comparação mudaram. Confira as ofertas atuais.';
        }
        requestAnimationFrame(() => window.scrollTo(0, secao ?
            window.scrollY + secao.getBoundingClientRect().top - estado.topo : estado.y));
    }
    document.addEventListener('click', evento => {
        const link = evento.target.closest('a[data-retomar-feira]');
        const estado = ler();
        if (link && estado && link.href === estado.url) {
            try { sessionStorage.setItem(voltar,estado.url); } catch { /* Navegação nativa. */ }
        }
    });
    window.addEventListener('pageshow', evento => {
        adaptar();
        if (evento.persisted && ler()?.url === location.href && document.querySelector('form.busca')) {
            sessionStorage.setItem(voltar,location.href);
        }
        if (!evento.persisted) retomar();
    });
    return {gravar,adaptar};
})();
