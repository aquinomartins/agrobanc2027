# Atualização da conversa da feira

A publicação organiza os blocos de comparação em ordem crescente. Quando uma dupla contém ofertas de datas diferentes, a data mais recente posiciona o bloco na conversa. Cada recado mostra a hora da sua oferta. Datas e horas usam o fuso de Brasília. O dia de retirada continua no cartão.

Na página principal, os cartões de uma dupla ficam lado a lado. O recado da oferta da esquerda aparece acima dos cartões. O da direita aparece abaixo, antes da análise. Cada cartão mostra o nome da banca, a foto e os dados da oferta nessa ordem. A bandeirinha salva a oferta. Quando houver uma alternativa, o botão de troca fica junto de **Ver oferta**.

A troca percorre as alternativas compatíveis com os filtros. Ao chegar ao fim, a sequência recomeça. O cartão do outro lado continua na comparação. O botão aparece quando existe uma alternativa para aquele lado.

## Instalar pelo cPanel

Se já aplicou a atualização anterior da conversa, substitua `index.php`, `loja.php` e `feira.css` na raiz pública e `Feira/Vista.php` na pasta privada. O ZIP também reúne os arquivos da atualização anterior para instalações que ainda precisam dela.

1. Faça uma cópia dos arquivos atuais indicados abaixo. Use a pasta `agrobanc.com.br` como raiz pública.
2. Faça o upload de `index.php`, `loja.php`, `feira.css`, `feira.js` e `feira-fundo.webp` para a raiz pública.
3. Na pasta privada usada pelo `ligacao.php`, atualize `Feira/Catalogo.php`, `Feira/Comparacoes.php`, `Feira/Descoberta.php`, `Feira/Vista.php`, `Feira/formatar.php` e `Nucleo/Precos.php`.
4. Abra o site no celular ou recarregue no navegador com **Ctrl + F5**. Role a conversa e confira o cabeçalho e a pesquisa. Escolha um produto com três ofertas compatíveis e use o botão de troca pelo menos três vezes. Confira as datas e o aviso verde.

Esta atualização é só de arquivos. Os dois arquivos `config.php` e o `ligacao.php` existentes ficam onde estão. Para voltar à interface anterior, restaure os arquivos da cópia e conserve o `Nucleo/Precos.php` desta atualização. Ele mantém a reprodução das decisões de troca circular registradas durante o uso.
