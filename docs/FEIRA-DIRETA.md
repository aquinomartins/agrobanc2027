# Feira direta · Acesso e publicação

## Acesso pelo dispositivo

O cadastro confirma o e-mail e abre **Minha conta** na mesma operação. Nas visitas seguintes, a conta é restaurada no navegador pelo cookie do dispositivo. A lembrança vale por 90 dias sem uso e é renovada periodicamente enquanto o dispositivo é usado. O retorno não carrega a elevação administrativa. **Sair**, redefinir a senha, revogar o dispositivo e remover os cookies encerram a lembrança correspondente.

O servidor conserva só o hash da prova de longa duração. O cookie é HTTPS, HttpOnly e limitado ao host, assim como o cookie de sessão PHP. A chave de acesso é opcional para compradores e comerciantes. O controle com chave de acesso continua disponível para operadores da administração.

## Da câmera à feira

1. Use a câmera no cabeçalho ou selecione **Publicar produto** em **Minha conta**. A banca pessoal já existe com o nome da conta. Quem já é titular preserva seu vínculo e o nome de sua banca. Suspensões existentes continuam aplicadas.
2. Escolha a foto, digite o produto, informe o preço do pacote, conteúdo, estoque e retirada. O prazo para encomendar termina no início da retirada. Indique cidade ou região se desejar. O formulário parte de **Compra direta para retirada** ativada e permite ajustar essa escolha.
3. Em **Categoria, descrição e opções de venda**, deixe a sugestão automática ou selecione a categoria. A plataforma sugere categorias pelo nome e pela unidade. Nomes sem correspondência entram em **Outros** da unidade escolhida. Em **Minha banca → Categorias dos meus produtos**, o titular pode confirmar ou corrigir a categoria posteriormente.
4. Depois de **Publicar oferta**, abra a banca pelo link da confirmação. Na página inicial, a categoria filtra os grupos. Dentro do grupo, é possível salvar e trocar uma oferta, abrir a comparação ou chegar à banca. Produtos têm de coincidir no nome normalizado, unidade, variedade e região para entrar na mesma comparação.

Uma oferta avulsa fica em um cartão. Com duas bancas compatíveis, a feira mostra a análise e os dois cartões. A troca aparece quando há outra oferta que pode substituir um dos cartões e manter o outro. Para aproveitar o cadastro de uma oferta avulsa, use **Anunciar este produto**. O formulário traz nome, unidade e variedade como referência. Confira a região de retirada da sua banca e informe preço, conteúdo, estoque e foto da nova oferta.

A publicação grava a foto reprocessada, o produto, o estoque e a oferta na mesma transação. Uma falha desfaz esse conjunto. Um reenvio com a mesma chave recupera a publicação registrada. O cadastro de produtos e a classificação não exigem aprovação prévia.

O formulário aceita uma foto de até 4 MB e reduz imagens maiores que 360 kB no navegador antes do envio. Se a hospedagem recusar o tamanho do corpo com HTTP 413, o formulário repete o envio uma vez com a foto reduzida para até 40 kB quando a primeira versão ultrapassava esse tamanho. A validação e o processamento final da foto continuam no PHP.

## Instalação e retorno

1. Faça backup do banco e dos arquivos. Após 012, importe **013_feira_direta.sql** pelo phpMyAdmin, confira **agb_migracao** e aplique os privilégios abaixo.
2. Instale a dupla **raiz-www.zip** e **agrobanc_privado.zip** da mesma execução de **agrobanc-www**. Na raiz entram **publicar.php** e **publicar.js**. Preserve **ligacao.php** e os dois **config.php** da hospedagem.
3. Faça um cadastro de teste e valide o link de e-mail. Reabra a aplicação no mesmo navegador, publique pela câmera, compare duas ofertas e faça um pedido de teste. Confira também **Sair**, região, estoque e compra direta.
4. Para retornar ao par anterior, preserve as tabelas e o histórico registrados depois da 013. A versão anterior usa suas regras de sessão e catálogo. A migração habilita perfis anteriormente pendentes e conserva perfis suspensos. Confirme os perfis habilitados antes de reabrir uma instalação revertida.

| Conexão | Tabela | Privilégio adicional |
| --- | --- | --- |
| Feira | agb_categoria, agb_produto_referencia, agb_classificacao_banca | SELECT |
| Contas | agb_classificacao_banca | SELECT, INSERT e UPDATE de categoria e origem |
| Contas | agb_banca_perfil | UPDATE de regiao |

A conta de Contas precisa manter INSERT em agb_banca, agb_membro, agb_banca_perfil, agb_regiao, agb_produto e agb_produto_referencia, além de SELECT, INSERT e UPDATE em agb_dispositivo. Para uma concessão por coluna em agb_dispositivo, o fluxo usa UPDATE de resumo, criado, visto, revogado, lembranca e lembrar_ate.

## Quando o formulário fica carregando

Confira se `publicar.php`, `publicar.js` e `rede.js` da mesma entrega estão na raiz pública. Faça uma cópia dos arquivos a substituir, envie os scripts e substitua `publicar.php` por último. O ZIP de atualização inclui os arquivos públicos da tela de publicação. Preserve `acesso.php`, `ligacao.php` e as configurações privadas. Esta atualização dispensa SQL.

Abra **Publicar produto** com a conta conectada e confira o nome da banca e os campos. Publique uma oferta com uma conta de homologação e abra **Ver oferta na banca**. Se a tela mostrar uma falha, anote a mensagem e a referência, se houver. Para voltar à versão anterior, restaure os arquivos da cópia.

## Quando o formulário abre, mas a publicação falha

- Se a mensagem indica permissões do banco, confira as concessões acima no usuário MySQL de **Contas**. Carregar a banca e as categorias confirma a leitura. Gravar exige os privilégios de catálogo e, ao informar a cidade, UPDATE de `agb_banca_perfil.regiao`. Se a cidade ainda não existe, exige também INSERT em `agb_regiao`.
- Se a mensagem indica a estrutura do banco, confira a `013` em `agb_migracao` e a existência da tabela `agb_classificacao_banca` no banco usado por **Contas**. Confira também as migrações anteriores e os valores de `SHA256.txt` da versão instalada.
- Se a hospedagem ainda recusar o tamanho do envio (HTTP 413) após a redução automática, escolha uma foto menor e informe o limite observado ao provedor. O envio inclui a foto em base64 e os campos da oferta. O guia do [catálogo](CATALOGO.md) lista os requisitos da hospedagem.
- Em caso de erro no servidor, copie a **Referência** da tela e procure a mesma referência no `error_log` do PHP. Se estiver usando uma versão que mostra apenas “Resposta indisponível”, localize a chamada `acesso.php?foto=1` na aba **Rede** do navegador. Para pedir suporte, informe o horário, o status HTTP e, quando a resposta for JSON, apenas os campos `erro` e `ref`. Se a tentativa ficou sem confirmação, reenvie com os mesmos dados na aba aberta para manter a mesma chave de publicação.
