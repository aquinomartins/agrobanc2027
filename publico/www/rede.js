'use strict';

async function jsonAgrobanc(url, opcoes = {}, prazo = 12000) {
    const controlador = new AbortController();
    const timer = setTimeout(() => controlador.abort(), prazo);
    try {
        const resposta = await fetch(url, {...opcoes, signal:controlador.signal});
        const corpo = await resposta.text();
        let json = null;
        try { json = JSON.parse(corpo); } catch { /* A hospedagem também pode responder com uma página HTML. */ }
        return {resposta, json};
    } catch (erro) {
        if (!controlador.signal.aborted) throw erro;
        const demora = new Error('TimeoutError');
        demora.name = 'TimeoutError';
        throw demora;
    } finally {
        clearTimeout(timer);
    }
}

function erroAgrobanc(resposta, json) {
    const codigo = typeof json?.erro === 'string' ? json.erro : 'resposta';
    const erro = new Error(codigo);
    erro.codigo = codigo;
    erro.status = resposta.status;
    const ref = json?.ref || resposta.headers.get('X-Request-Id');
    if (/^[a-f0-9]{24}$/.test(ref)) erro.ref = ref;
    return erro;
}

function avisoRedeAgrobanc(erro) {
    if (erro.name === 'TimeoutError') return 'A conexão demorou para responder. Tente novamente.';
    if (erro.message === 'origem') return 'O endereço atual não corresponde ao endereço configurado para o Agrobanc. Abra o endereço oficial da instalação.';
    if (erro.status >= 500) return 'O serviço de contas está indisponível. Tente novamente.' + (erro.ref ? ` Referência ${erro.ref}.` : '');
    if (erro.message === 'resposta' && erro.status >= 400) return `O servidor respondeu com HTTP ${erro.status}. Tente novamente.`;
    return '';
}

function chaveAcaoAgrobanc() {
    return Array.from(crypto.getRandomValues(new Uint8Array(16)), byte => byte.toString(16).padStart(2,'0')).join('');
}

const retornoContaAgrobanc = {
    entrada(destino = new URL(location.href)) {
        const entrada = new URL('conta.php', location.href);
        entrada.searchParams.set('voltar','feira');
        entrada.searchParams.set('retorno', destino.pathname + destino.search + destino.hash);
        return entrada.href;
    },
    destino() {
        const parametros = new URLSearchParams(location.search);
        if (parametros.get('voltar') !== 'feira') return null;
        let salvo;
        try {
            salvo = sessionStorage.getItem('agrobanc-retorno') || sessionStorage.getItem('agrobanc-demo-retorno');
            sessionStorage.removeItem('agrobanc-retorno');
            sessionStorage.removeItem('agrobanc-demo-retorno');
        } catch { /* O parâmetro da navegação continua disponível. */ }
        const inicio = new URL('index.php', location.href);
        const base = new URL('.', inicio);
        const telas = ['', 'index.php', 'loja.php', 'atendimento.php', 'pedido.php', 'suporte.php', 'publicar.php', 'avisos.php'];
        try {
            const destino = new URL(parametros.get('retorno') || salvo || inicio, base);
            if (destino.origin === base.origin && destino.pathname.startsWith(base.pathname) &&
                telas.includes(destino.pathname.slice(base.pathname.length))) return destino.href;
        } catch { /* Endereço de retorno inválido. */ }
        return inicio.href;
    }
};
