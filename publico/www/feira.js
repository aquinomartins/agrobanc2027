'use strict';

const avisados = new WeakSet();
async function registrarOferta(card, evento) {
    const id = card.closest('[data-par]').dataset.par;
    try {
        await fetch('feira.php', {
            method: 'POST', keepalive: true,
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id, posicao: Number(card.dataset.posicao), evento})
        });
    } catch {
        // A coleta de eventos não interfere na leitura.
    }
}

for (const detalhe of document.querySelectorAll('details[data-verifica]')) {
    const botao = detalhe.querySelector('summary');
    const texto = botao.textContent;
    detalhe.addEventListener('toggle', async () => {
        botao.textContent = detalhe.open ? 'Fechar detalhes' : texto;
        if (!detalhe.open) return;
        const secao = detalhe.closest('[data-par]');
        const estado = secao.querySelector('.estado-par');
        try {
            const resposta = await fetch('feira.php?id=' + encodeURIComponent(secao.dataset.par), {cache: 'no-store'});
            if (resposta.status === 409 || resposta.status === 404) {
                estado.textContent = 'As condições desta comparação mudaram. Atualize a feira para conferir.';
                secao.querySelectorAll('details[data-verifica]').forEach(d => { d.open = false; });
                return;
            }
            if (!resposta.ok) throw new Error();
            estado.textContent = '';
            const card = detalhe.closest('[data-posicao]');
            if (card) registrarOferta(card, 'abrir');
        } catch {
            estado.textContent = 'A conferência está indisponível. Tente novamente.';
        }
    });
}

if ('IntersectionObserver' in window) {
    const visiveis = new Map();
    const cards = document.querySelectorAll('[data-posicao]');
    const observador = new IntersectionObserver(eventos => {
        for (const e of eventos) {
            const alvo = e.target;
            clearTimeout(visiveis.get(alvo));
            visiveis.delete(alvo);
            if (!document.hidden && e.intersectionRatio >= 0.5 && !avisados.has(alvo)) {
                visiveis.set(alvo, setTimeout(() => {
                    if (document.hidden) return;
                    avisados.add(alvo);
                    observador.unobserve(alvo);
                    registrarOferta(alvo, 'visivel');
                }, 650));
            }
        }
    }, {threshold: 0.5});
    document.addEventListener('visibilitychange', () => {
        for (const tempo of visiveis.values()) clearTimeout(tempo);
        visiveis.clear();
        for (const card of cards) {
            observador.unobserve(card);
            if (!document.hidden && !avisados.has(card)) observador.observe(card);
        }
    });
    cards.forEach(card => observador.observe(card));
}
