# Atualização da conversa da feira

A publicação organiza os blocos de comparação em ordem crescente. Quando uma dupla contém ofertas de datas diferentes, a data mais recente posiciona o bloco na conversa. Cada recado mostra a hora da sua oferta. Datas e horas usam o fuso de Brasília. O dia de retirada continua no cartão. A feira abre no fim da conversa. Role para cima para ver ofertas antigas. O acesso a uma página mais antiga fica no alto da conversa.

Na página principal, os cartões de uma dupla ficam lado a lado. O recado da oferta da esquerda aparece acima dos cartões. O da direita aparece abaixo, antes da análise. Cada cartão mostra o nome da banca, a foto e os dados da oferta nessa ordem. A bandeirinha salva a oferta. Quando houver uma alternativa, o botão de troca fica junto de **Ver oferta**.

A troca percorre as alternativas compatíveis com os filtros. Ao chegar ao fim, a sequência recomeça. O cartão do outro lado continua na comparação. O botão aparece quando existe uma alternativa para aquele lado.

O bloco **Análise Agrobanc** começa recolhido. A linha mostra a inicial da banca com o menor preço e a economia por unidade comparável. Em caso de empate, mostra **Mesmo preço**. Toque para ver o gráfico, a diferença percentual, o critério e o identificador da comparação. O título do produto e o link no painel aberto levam ao comparador. A análise acompanha a troca de oferta e conserva a abertura enquanto o par é atualizado.

Na página principal, a barra inferior acompanha a rolagem. Ela mostra Emoji, Mensagem, Anexar arquivo, Câmera e Microfone. Os cinco controles estão desativados enquanto suas funções são definidas.

## Instalar pelo cPanel

Se já instalou a atualização do PR #19, substitua `index.php`, `loja.php`, `feira.css` e `feira.js` na raiz pública e `Feira/Vista.php` na pasta privada. O ZIP inclui os arquivos das atualizações anteriores.

1. Faça uma cópia dos arquivos atuais indicados abaixo. Use a pasta `agrobanc.com.br` como raiz pública.
2. Faça o upload de `index.php`, `loja.php`, `feira.css`, `feira.js` e `feira-fundo.webp` para a raiz pública.
3. Na pasta privada usada pelo `ligacao.php`, atualize `Feira/Catalogo.php`, `Feira/Comparacoes.php`, `Feira/Descoberta.php`, `Feira/Vista.php`, `Feira/formatar.php` e `Nucleo/Precos.php`.
4. Abra o site no celular ou recarregue no navegador com **Ctrl + F5**. Confira se a feira abre pelas ofertas mais recentes. Toque em **Análise Agrobanc** para abrir o gráfico e toque de novo para recolhê-lo. Compare três ofertas compatíveis e veja se o resumo, a banca em vantagem e o gráfico acompanham a troca.

Esta atualização é só de arquivos. Os dois arquivos `config.php` e o `ligacao.php` existentes ficam onde estão. Para voltar à interface anterior, restaure os arquivos da cópia e conserve o `Nucleo/Precos.php` desta atualização. Ele mantém a reprodução das decisões de troca circular registradas durante o uso.
