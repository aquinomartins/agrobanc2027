'use strict';

function apresentarTermos(termos, dados) {
    termos.replaceChildren();
    const dataHora = new Intl.DateTimeFormat('pt-BR', {dateStyle:'short',timeStyle:'short',timeZone:'America/Sao_Paulo'});
    const dadosMonetarios = new Intl.NumberFormat('pt-BR', {style:'currency',currency:'BRL'});
    const moeda = centavos => dadosMonetarios.format(centavos / 100);
    const numero = new Intl.NumberFormat('pt-BR');
    const data = instante => dataHora.format(new Date(instante * 1000));
    const medida = (valor, unidade) => numero.format(valor) + ' ' + unidade;
    const linhas = [
        ['Banca', dados.vendedor], ['Produto', dados.nome], ['Lote', dados.lote], ['Revisão', dados.revisao],
        ['Quantidade', dados.pacotes + ' pacote(s) · ' + medida(dados.quantidade, dados.unidade)],
        ['Conteúdo por pacote', medida(dados.conteudo, dados.unidade)], ['Preço por pacote', moeda(dados.preco)],
        ['Subtotal', moeda(dados.subtotal)], ['Modalidade', dados.modalidade === 'entrega' ? 'Entrega a combinar' : 'Retirada'],
        ['Encargos', dados.encargos === null ? 'Frete a combinar' : moeda(dados.encargos)],
        ['Total', dados.total === null ? 'A combinar após cotar o frete' : moeda(dados.total)],
        ['Janela de retirada', data(dados.retirada) + ' a ' + data(dados.ate)], ['Local de retirada', dados.ponto],
        ['Prazo do anúncio', data(dados.limite)]
    ];
    if (dados.validade) linhas.push(['Revisão válida até', data(dados.validade)]);
    for (const [nome, valor] of linhas) {
        const dt = document.createElement('dt');
        const dd = document.createElement('dd');
        dt.textContent = nome;
        dd.textContent = valor;
        termos.append(dt, dd);
    }
}
