'use strict';
for (const detalhe of document.querySelectorAll('details')) {
    const botao = detalhe.querySelector('summary');
    const texto = botao.textContent;
    detalhe.addEventListener('toggle', () => {
        botao.textContent = detalhe.open ? 'Fechar detalhes' : texto;
    });
}
