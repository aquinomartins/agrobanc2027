# Atualização da conversa da feira

A publicação organiza os blocos de comparação em ordem crescente. Quando uma dupla contém ofertas de datas diferentes, a data mais recente posiciona o bloco na conversa. Cada recado mostra a hora da sua oferta. Datas e horas usam o fuso de Brasília. O dia de retirada continua no cartão. A feira abre no fim da conversa. Role para cima para ver ofertas antigas. O acesso a uma página mais antiga fica no alto da conversa.

Na página principal, os cartões de uma dupla ficam lado a lado. O recado da oferta da esquerda aparece acima dos cartões. O da direita aparece abaixo, antes da análise. Cada cartão mostra o nome da banca, a foto e os dados da oferta nessa ordem. A bandeirinha salva a oferta. Quando houver uma alternativa, o botão de troca fica junto de **Ver oferta**.

A troca percorre as alternativas compatíveis com os filtros. Ao chegar ao fim, a sequência recomeça. O cartão do outro lado continua na comparação. O botão aparece quando existe uma alternativa para aquele lado.

O bloco **Análise Agrobanc** começa recolhido. A linha mostra a inicial da banca com o menor preço e a economia por unidade comparável. Em caso de empate, mostra **Mesmo preço**. Toque para ver o gráfico, a diferença percentual, o critério e o identificador da comparação. O título do produto e o link no painel aberto levam ao comparador. A análise acompanha a troca de oferta e conserva a abertura enquanto o par é atualizado.

Os atalhos **Peso**, **Retirada** e **Preço** abrem o campo correspondente. Use **Aplicar filtros** no painel para confirmar a seleção. O menu abre **Favoritos** em uma área visível. O nome do vendedor abre a banca. **Ver oferta** navega diretamente ao anúncio. A página da oferta confere a disponibilidade e avisa quando a comparação anterior perdeu a validade.

A bandeirinha confirma quando uma oferta foi salva ou removida dos favoritos. O aviso aparece sem movimentar a feira. Quando é preciso entrar, o atalho leva à conta e retorna à oferta correspondente.

Na página principal, a barra inferior acompanha a rolagem. Ela mostra Emoji, Mensagem, Anexar arquivo, Câmera e Microfone. Os cinco controles estão desativados enquanto suas funções são definidas.

Na banca, no comparador, na conta, na publicação e nas telas de atendimento, o cabeçalho continua visível. O rodapé dá acesso a Feira, Conversas, Publicar e Minha conta. Favoritos, Atendimento, Minha conta e Publicar produto mostram o resultado ou um aviso em caso de falha. O retorno após entrar usa o endereço da tela que pediu a conta, inclusive com armazenamento do navegador bloqueado.

## Instalar pelo cPanel

O ZIP contém os arquivos cumulativos. Consulte `SHA256.txt` para a lista completa de destinos.

Se o PR #23 já estiver instalado, a correção da bandeirinha requer `Feira/Vista.php` na pasta privada e `index.php`, `loja.php`, `feira.css` e `pessoal.js` na raiz pública. Depois da instalação, confira a bandeirinha em uma oferta mais abaixo na conversa com a conta conectada.

Se o PR #22 já estiver instalado, substitua `Feira/Vista.php` na pasta privada e `index.php`, `loja.php`, `feira.css` e `feira.js` na raiz pública. A atualização dá ao botão **Ver oferta** uma linha própria de ações e mantém o link disponível se o Chrome ainda estiver usando o JavaScript antigo. Toque nos dois cartões de uma comparação para conferir se cada um abre o anúncio correspondente.

1. Faça uma cópia protegida dos arquivos a substituir. Confirme em **Domínios** o diretório público do Agrobanc e consulte `ligacao.php` para identificar o diretório privado.
2. Envie o conteúdo de `privado/` do ZIP para a pasta privada. Quem instalou o PR #21 precisa substituir apenas `Feira/Comparacoes.php` e `Feira/Vista.php` nesse destino.
3. Envie `interface.php` e `rede.js` de `publico/` para a raiz pública. Envie os demais arquivos dessa pasta para o mesmo destino. As páginas precisam ficar ao lado dos scripts que carregam.
4. Preserve o `ligacao.php`, `acesso.php`, os dois `config.php` e os arquivos locais que identificam a sessão existente. Esta atualização é só de arquivos.
5. Abra a feira no celular. Toque em **Ver oferta**, confira o anúncio e teste os favoritos. Entre em **Minha conta** se o app pedir. Abra **Conversar com** e confira a conversa da oferta. Abra **Publicar produto** pelo ícone da câmera, confira a banca e teste o formulário em uma conta de homologação.

Se Conta, Atendimento e Publicação exibirem juntos uma falha de serviço, confira o retorno de `acesso.php` na aba **Rede**. Um erro de origem indica uma diferença entre o host em uso e `dominio` da configuração privada de Contas. Use o mesmo host HTTPS nos dois arquivos de configuração. Para 503, anote a referência exibida e confira a ligação, a conexão e as permissões da conta do banco. Em instalações de demonstração, mantenha o namespace de sessão já instalado.

Para voltar à interface anterior, restaure os arquivos da cópia e conserve o `Nucleo/Precos.php` que reproduz as decisões de troca circular registradas durante o uso.
