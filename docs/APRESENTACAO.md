# Demonstração do Agrobanc

Use uma instalação de homologação com HTTPS e banco exclusivo. A demonstração tem seis bancas com login, três compradores e uma conta reservada à auditoria. São nove ofertas disponíveis em três grupos, com fotos, preços, estoque e retirada em São Sebastião, DF, com a região marcada como demonstração. O histórico começa com quatro pedidos, dois concluídos, um em preparo e um confirmado, além de uma conversa entre comprador e feirante. As contas usam endereços fictícios e já podem entrar por senha.

## Instalar pelo cPanel

1. Em **Domínios**, confira a raiz do subdomínio de demonstração. Use o subdomínio de homologação existente se estiver livre. Confira o HTTPS no endereço que será usado durante a apresentação.
2. Em **Bancos de dados MySQL**, crie uma base vazia só para esta demonstração e duas conexões de aplicação, **Feira** e **Contas**. No phpMyAdmin, importe `01-instalar-migracoes.sql` nessa base. O arquivo reúne as migrações de 001 a 015 em ordem. Depois importe `dados-apresentacao.sql`. O resultado esperado é `demonstracao_inserida = 1`. Importe o arquivo de dados completo pela aba **Importar**, pois ele contém imagens.
3. Conceda os privilégios das conexões usando `permissoes-mysql.sql`. Substitua `BANCO_DEMO`, `USUARIO_FEIRA` e `USUARIO_CONTAS` pelos nomes completos usados no cPanel e confirme o host dos usuários. Se o phpMyAdmin recusar `GRANT`, use **Bancos de dados MySQL → Adicionar usuário ao banco** no cPanel. Associe as duas contas exclusivamente ao banco de demonstração. Marque **SELECT, INSERT, UPDATE** para Feira e **SELECT, INSERT, UPDATE, DELETE** para Contas. Essa alternativa concede permissões no banco inteiro da demonstração. Use a concessão por tabela em instalações com dados reais.
4. Extraia `agrobanc_privado.zip` em uma pasta privada exclusiva, fora de todas as raízes web. Extraia `raiz-www.zip` diretamente na raiz do subdomínio de demonstração. Em uma homologação que já existe, guarde os arquivos e as configurações anteriores antes de substituir qualquer coisa. Use o caminho absoluto da pasta privada no retorno de `ligacao.php`.
5. Na pasta privada, configure `Feira/config.php` e `Contas/config.php` a partir dos respectivos exemplos. Nos dois arquivos, informe o mesmo banco de demonstração e o host HTTPS exato em `dominio`, sem o prefixo `https://`. Em cada arquivo, informe a credencial MySQL da conexão correspondente. Em Contas, use o e-mail de remetente já autorizado na hospedagem e gere um `segredo` exclusivo com 64 caracteres hexadecimais minúsculos. O login das contas do kit dispensa e-mail de validação. Mantenha os SQL, arquivos de credenciais e ZIPs fora da raiz web.
6. Abra a feira e confira as três seções. Abra **Minha conta** e entre como Marina usando o arquivo privado `acessos-demonstracao.txt`. Feche e reabra a aba para confirmar a sessão lembrada. Separe outra janela ou perfil do navegador já conectado como Rita para mostrar as vendas. Configure o acesso administrativo antes do ensaio se ele entrar no roteiro.

## Preparar a administração

O papel desta conta é **auditoria**. Ela consulta pedidos e resultados, com acesso concedido por sete dias. Compradores e feirantes usam apenas a senha no primeiro acesso e mantêm a sessão no dispositivo.

1. Defina `'chaves' => true` em `Contas/config.php` da demonstração. Entre com `auditoria-demo@example.invalid` no navegador que você levará para a apresentação.
2. Abra `conta.php?seguranca=1`. Em **Chaves de acesso**, registre uma chave no aparelho. Se aparecer mais de uma chave ativa, conserve somente a aprovada para o ensaio.
3. No phpMyAdmin, selecione o banco da demonstração e execute `autorizar_auditoria_demo.sql`. Confira `autorizacoes = 1` e a data de validade exibida.
4. Volte para **Minha conta** e, em **Administração**, confirme senha e chave. A confirmação administrativa vale por cinco minutos e pode ser refeita.

## Apresentar em três a cinco minutos

1. **Feira.** Entre como Marina. Pesquise `açaí`, escolha a aba **Menor preço** e toque em ↻ para substituir uma das ofertas. Aponte como o preço por kg e a análise da dupla mudam. Salve uma oferta no marcador.
2. **Banca.** Toque em **Rita** no cartão. Mostre as ofertas daquela banca, os recados e a opção de conversar. A conversa de Marina com Rita sobre dois pacotes de açaí já tem mensagens.
3. **Detalhe.** Abra **Ver detalhes e comparar** na polpa de açaí. Use **Comparar ofertas semelhantes** e toque em **Trocar oferta**. A oferta original permanece na comparação. Abra **Comprar para retirada**, revise um pacote e confirme. O pedido usa apenas o estoque fictício, com pagamento tratado na retirada.
4. **Vendas e auditoria.** Em outro perfil do navegador, use a conta de Rita. Em **Minha conta**, selecione **Minha banca · Rita** e abra **Pedidos da banca** para ver a compra chegar. Se o cliente quiser ver a administração, abra a conta de auditoria que você já preparou.

Para atualizar a validade das ofertas, gere novamente os dados e importe em outra base vazia. O SQL retorna `demonstracao_inserida = 0` ao encontrar uma base ocupada. Para encerrar o ensaio, desative a instalação de demonstração ou volte a apontar a homologação para seus diretórios e banco anteriores.

## Regenerar o kit local

Com as dependências de [laboratório](../README.md), aponte `AGROBANC_APRESENTACAO` para um diretório privado vazio e execute `php ferramentas/revisar.php --sem-caderno --navegador`. O ensaio cria o banco descartável, registra compras pelo fluxo HTTP, testa a importação do resultado e exporta os dados e as credenciais fictícias nesse diretório. Os dois ZIPs de instalação e as migrações ficam em `entrega/www/`. Se estiver preparando o kit à mão, importe as migrações em ordem ou reúna os quinze arquivos numerados em `01-instalar-migracoes.sql`. O script de auditoria fica em `banco/operacao/`.
