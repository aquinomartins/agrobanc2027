# Feira direta · Acesso e publicação

## Acesso pelo dispositivo

O cadastro confirma o e-mail e abre **Minha conta** na mesma operação. Nas visitas seguintes, a conta é restaurada no navegador pelo cookie do dispositivo. A lembrança vale por 90 dias sem uso e é renovada periodicamente enquanto o dispositivo é usado. O retorno não carrega a elevação administrativa. **Sair**, redefinir a senha, revogar o dispositivo e remover os cookies encerram a lembrança correspondente.

O servidor conserva só o hash da prova de longa duração. O cookie é HTTPS, HttpOnly e limitado ao host, assim como o cookie de sessão PHP. A chave de acesso é opcional para compradores e comerciantes. O controle com chave de acesso continua disponível para operadores da administração.

## Da câmera à feira

1. Use a câmera no cabeçalho ou selecione **Publicar produto** em **Minha conta**. A banca pessoal já existe com o nome da conta. Quem já é titular preserva seu vínculo e o nome de sua banca. Suspensões existentes continuam aplicadas.
2. Escolha a foto, digite o produto, informe o preço do pacote, conteúdo, estoque e retirada. O prazo para encomendar termina no início da retirada. Indique cidade ou região se desejar. O formulário parte de **Compra direta para retirada** ativada e permite ajustar essa escolha.
3. Em **Categoria para comparação**, selecione uma categoria existente, use a sugestão automática ou escolha **Adicionar categoria** e informe o nome. A categoria tem a unidade escolhida para o produto. Se o nome já existir para essa unidade, a feira reaproveita a categoria. Use categorias específicas para produtos que o comprador pode comparar.
4. Depois de **Publicar oferta**, abra a banca pelo link da confirmação. Na feira, ofertas de bancas diferentes formam pares pela categoria, região e unidade. Cada cartão mostra o nome declarado pelo vendedor. Diferenças de nome e variedade podem ocorrer na dupla. A busca por nome e o filtro de variedade continuam restrições quando selecionados.
5. Uma oferta avulsa fica em um cartão. A troca aparece quando há outra oferta compatível que pode substituir um dos cartões. **Anunciar este produto** preenche o nome, a unidade, a variedade e a categoria de uma oferta como referência. Confira a região de retirada da sua banca e preencha os demais dados.

Em **Minha conta → Minha banca**, abra o produto. **Editar produto** cria uma revisão com o nome do anúncio, a categoria e os termos da oferta. A unidade e o conteúdo do pacote vêm do lote. O estoque é ajustado no painel de estoque. Se a oferta estava ativa, a revisão só entra na feira quando passar pelas mesmas validações da publicação. **Excluir produto** retira o anúncio da feira e da lista de produtos ativos. Pedidos e conversas existentes continuam acessíveis.

A categoria selecionada explicitamente vale para a revisão da oferta. Para ofertas anteriores e ofertas sem categoria explícita, a feira usa a classificação atual da banca ou a categoria de referência do produto. Produtos sem categoria seguem o agrupamento anterior.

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

## Atualização das categorias e dos produtos

1. Faça backup da base e dos arquivos. Importe `016_gestao_ofertas.sql` depois da 015 no banco usado pela instalação. A migração cria tabelas de revisão e arquivamento sem alterar registros existentes.
2. Na conexão **Feira**, conceda `SELECT` em `agb_oferta_catalogo` e `agb_oferta_arquivada`. Na conexão **Contas**, conceda `SELECT, INSERT` nas duas tabelas. A criação de categorias usa o privilégio `INSERT` que Contas já deve ter em `agb_categoria`. Preserve os privilégios anteriores.
3. Instale os arquivos de `privado/` na pasta privada e os de `publico/` na raiz web, conforme o manifesto. Preserve `config.php`, `ligacao.php` e `acesso.php`.
4. Em homologação, publique em duas bancas da mesma região com a mesma categoria e unidade. Confira os cartões e acrescente uma terceira oferta para testar a troca. Edite uma oferta e confira a nova revisão. Exclua uma oferta e confira a feira e os pedidos já feitos.

Para voltar à versão anterior, restaure os arquivos da cópia e preserve o banco com as novas tabelas. As exclusões continuam pausadas na versão anterior. Nessa versão, as categorias e os nomes definidos por revisão voltam a ser exibidos conforme o cadastro original do produto.

## Quando o formulário fica carregando

Confira se `publicar.php`, `publicar.js` e `rede.js` da mesma entrega estão na raiz pública. Faça uma cópia dos arquivos a substituir, envie os scripts e substitua `publicar.php` por último. O ZIP de atualização inclui os arquivos públicos da tela de publicação. Preserve `acesso.php`, `ligacao.php` e as configurações privadas. Esta atualização dispensa SQL.

Abra **Publicar produto** com a conta conectada e confira o nome da banca e os campos. Publique uma oferta com uma conta de homologação e abra **Ver oferta na banca**. Se a tela mostrar uma falha, anote a mensagem e a referência, se houver. Para voltar à versão anterior, restaure os arquivos da cópia.

## Quando o formulário abre, mas a publicação falha

- Se a mensagem indica permissões do banco, confira as concessões acima no usuário MySQL de **Contas**. Carregar a banca e as categorias confirma a leitura. Gravar exige os privilégios de catálogo e, ao informar a cidade, UPDATE de `agb_banca_perfil.regiao`. Se a cidade ainda não existe, exige também INSERT em `agb_regiao`.
- Se a mensagem indica a estrutura do banco, confira a `013` em `agb_migracao` e a existência da tabela `agb_classificacao_banca` no banco usado por **Contas**. Confira também as migrações anteriores e os valores de `SHA256.txt` da versão instalada.
- Se a hospedagem ainda recusar o tamanho do envio (HTTP 413) após a redução automática, escolha uma foto menor e informe o limite observado ao provedor. O envio inclui a foto em base64 e os campos da oferta. O guia do [catálogo](CATALOGO.md) lista os requisitos da hospedagem.
- Em caso de erro no servidor, copie a **Referência** da tela e procure a mesma referência no `error_log` do PHP. Se estiver usando uma versão que mostra apenas “Resposta indisponível”, localize a chamada `acesso.php?foto=1` na aba **Rede** do navegador. Para pedir suporte, informe o horário, o status HTTP e, quando a resposta for JSON, apenas os campos `erro` e `ref`. Se a tentativa ficou sem confirmação, reenvie com os mesmos dados na aba aberta para manter a mesma chave de publicação.
