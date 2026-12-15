'use strict';
const porId = id => document.getElementById(id);
let csrf = '';
let ocupado = false, resumo = '';
function aviso(texto, erro = false) {
  porId('aviso').className = erro ? 'erro' : '';
  porId('aviso').textContent = texto;
}
async function consultar(acao, chave) {
  const controlador = new AbortController();
  const limite = setTimeout(() => controlador.abort(), 15000);
  try {
    const resp = await fetch('verificar.php', {
      method: 'POST', credentials: 'same-origin', cache:'no-store', redirect:'error',
      headers: {'Content-Type':'application/json', 'X-Agrobanc':'E01', 'X-CSRF-Token':csrf},
      body: JSON.stringify({acao, chave}), signal: controlador.signal
    });
    if (!(resp.headers.get('Content-Type') || '').includes('application/json')) {
      throw new Error('A API não respondeu em JSON. Confira se o PHP está ativo e se a pasta foi enviada por inteiro.');
    }
    const dados = await resp.json();
    if (dados.erro) throw new Error(dados.erro + " Referência " + dados.requisicaoId + ".");
    if (!resp.ok && !(resp.status === 503 && Array.isArray(dados.itens))) throw new Error('Não foi possível concluir a verificação.');
    if (dados.csrf) csrf = dados.csrf;
    return dados;
  } finally { clearTimeout(limite); }
}
function exibir(dados) {
  const marcador = dados.marcador || 'Sem leitura';
  const titulo = dados.ok ? 'Verificações básicas aprovadas' : 'Há itens para conferir';
  porId('titulo').textContent = titulo;
  porId('painel').classList.toggle('pendente', !dados.ok);
  porId('marcador').textContent = marcador;
  porId('proximo').textContent = !dados.ok ? 'Confira as pendências abaixo e teste novamente.' :
    (marcador === 'FEIRA-01' ? 'Para conferir a atualização, importe 02_trocar.sql no phpMyAdmin e verifique de novo. Se já restaurou o marcador, encerre a sessão.' :
    'A alteração chegou à tela. Importe 03_restaurar.sql na mesma base e verifique o retorno a FEIRA-01.');
  const linhas = ['Agrobanc ' + dados.versao, new Date().toISOString(), titulo, marcador, 'Referência ' + dados.requisicaoId];
  const lista = porId('lista');
  lista.replaceChildren();
  for (const item of dados.itens) {
    const bloco = document.createElement('div');
    bloco.className = item.ok ? 'linha' : 'linha falhou';
    const nome = document.createElement('b'), status = document.createElement('span'), texto = document.createElement('p');
    nome.textContent = item.nome;
    status.textContent = item.ok ? '✓ OK' : 'Pendente';
    texto.textContent = item.texto;
    texto.className = 'ajuda';
    bloco.append(nome, status, texto);
    lista.append(bloco);
    linhas.push([item.nome, status.textContent, item.texto].join(' · '));
  }
  porId('extras').textContent = dados.extras.length ? 'Para etapas futuras, confira a disponibilidade de ' + dados.extras.join(', ') + '. Essas extensões não bloqueiam a leitura do marcador.' : 'As extensões consultadas para as próximas etapas estão disponíveis. Fotos e login ainda exigem testes próprios.';
  linhas.push(porId('extras').textContent);
  resumo = linhas.join('\n');
  porId('login').hidden = true;
  porId('resultados').hidden = false;
  aviso('Verificação concluída às ' + new Date().toLocaleTimeString('pt-BR', {timeZone:'America/Sao_Paulo'}) + ' (Brasília). Referência ' + dados.requisicaoId + '.');
}
async function executar(acao) {
  if (ocupado) return;
  if (location.protocol !== 'https:') {
    porId('chave').value = '';
    aviso('Abra o endereço de homologação com HTTPS antes de informar a chave.', true);
    return;
  }
  ocupado = true;
  const chave = porId('chave').value.trim();
  porId('chave').value = '';
  resumo = '';
  porId('texto').value = '';
  porId('texto').hidden = true;
  porId('resultados').hidden = true;
  porId('entrar').disabled = true;
  aviso('Consultando o servidor…');
  try {
    if (acao === 'sair') {
      await consultar('sair');
      csrf = '';
      porId('login').hidden = false;
      aviso('Sessão encerrada.');
    } else {
      if (acao === 'entrar') {
        if (!/^[0-9a-f]{48}$/.test(chave)) throw new Error('Use a chave de 48 caracteres gerada em INICIO.html.');
        await consultar('preparar');
        await consultar('entrar', chave);
      }
      exibir(await consultar('testar'));
    }
  } catch (e) {
    porId('login').hidden = false;
    aviso(e.name === 'AbortError' ? 'Tempo esgotado. Confira a conexão e tente entrar novamente.' :
      (e instanceof TypeError || e instanceof SyntaxError ? 'Sem resposta válida. Confira a conexão e os arquivos de teste.' : e.message), true);
  } finally { ocupado = false; porId('entrar').disabled = false; }
}
porId('entrar').onclick = () => executar('entrar');
porId('chave').onkeydown = e => { if (e.key === 'Enter') executar('entrar'); };
porId('repetir').onclick = () => executar('testar');
porId('sair').onclick = () => executar('sair');
porId('copiar').onclick = async () => {
  try {
    await navigator.clipboard.writeText(resumo);
    aviso('Resumo copiado.');
  } catch {
    const texto = porId('texto');
    texto.value = resumo;
    texto.hidden = false;
    texto.focus();
    texto.select();
    aviso('Selecione e copie o resumo abaixo.');
  }
};
if (location.protocol !== 'https:') {
  porId('chave').disabled = porId('entrar').disabled = true;
  aviso('Use o endereço HTTPS da homologação para iniciar.', true);
}
