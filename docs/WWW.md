# Agrobanc · Feira em www.agrobanc.com.br

O domínio principal usa o catálogo PHP com banco MySQL. O primeiro recorte permite consultar ofertas liberadas, pesquisar produtos, filtrar dias, ordenar preços e comparar bancas. A feira usa uma conexão própria para ler o catálogo e registrar comparações. A E03 acrescenta [contas e segurança](CONTAS.md) por outra conexão. A E04 acrescenta [bancas e publicação de ofertas](CATALOGO.md). A E05 acrescenta [busca, comparação por região e auditoria](COMPARACOES.md). A E06 integra a [feira interativa, os favoritos e a troca de ofertas](FEIRA.md). A primeira entrega da E07 acrescenta [conversa privada e cotação](ATENDIMENTO.md). A segunda entrega habilita [revisão, aceite e compromisso de estoque](PEDIDOS.md). A terceira entrega conclui [preparo, retirada e acompanhamento de compras](RETIRADAS.md). A E08.1 acrescenta [protocolos e conciliação de estoque](SUPORTE.md). A E08.2 acrescenta [avisos, agenda e resultados](AVISOS.md). A E08.3 acrescenta [resultados da operação e abastecimento](OPERACAO.md). A [feira direta](FEIRA-DIRETA.md) simplifica o acesso, a publicação e a compra. A E09.1 introduz a [gestão de versões em homologação](MECANISMOS.md). A E01 é um diagnóstico separado, exclusivo de homologação.

## 1. Fechar a listagem de arquivos antes de instalar

1. No cPanel em **Domínios**, confirme o diretório associado a `agrobanc.com.br` e ao alias `www`. Não altere a pasta principal de outros sites. Restrinja temporariamente essa raiz em **Privacidade do diretório** e confirme a restrição nos dois endereços. Em **Índices**, escolha **Sem indexação**. Essa segunda opção sozinha permite acesso por URL direta.
2. No **Gerenciador de arquivos**, mostre os arquivos ocultos. Guarde uma cópia protegida da instalação anterior e exporte o banco, se houver. Mova para fora de **todas** as raízes web as cópias do repositório, incluindo `agrobanc2027-main/`, `privado/`, `banco/`, `publico/`, `docs/`, `ferramentas/`, `testes/`, `INICIO.html`, arquivos de Git, compactados e SQL. Preserve `cgi-bin/`, certificados e arquivos do provedor. Não apague pastas que atendem a outros sites.
3. Se qualquer credencial ou chave real esteve nesses arquivos, revogue-a, substitua-a e revise os registros de acesso antes de liberar a consulta. Não envie senhas em capturas ou no GitHub.
4. Confirme AutoSSL para o domínio principal e para www. Configure HTTPS e o redirecionamento do domínio sem www para `https://www.agrobanc.com.br/` no painel, preservando caminho e consulta. Confirme o resultado antes de abrir ao público. PHP 8.3+ de 64 bits, PDO MySQL e acesso à pasta privada são necessários. Confirme a cobertura de atualizações de segurança do PHP e do MySQL com o provedor.

## 2. Obter a entrega no GitHub

Após o merge, abra **Actions → Agrobanc E01 a E09**. Selecione a execução verde da `main` correspondente ao commit integrado. Em **Artifacts**, baixe **agrobanc-www** e extraia no computador. O arquivo de orientações fica em `docs/`. Os dois ZIPs, o manifesto SHA256.txt e os quinze SQL ficam em `entrega/www/`. Confira as somas antes de personalizar. O ZIP inteiro do repositório não deve ser enviado ao cPanel.

## 3. Banco pelo phpMyAdmin

Use uma base exclusiva do domínio principal. Não reutilize a base da sonda. Confirme a base na aba **Estrutura**. Faça a importação com o operador de migrações, um arquivo por vez em UTF-8. Pare na primeira falha.

- Base nova e vazia — `001_fundacao.sql`, `002_revisoes.sql`, `003_publicacao.sql`, `004_contas.sql`, `005_catalogo.sql`, `006_comparacoes.sql`, `007_feira.sql`, `008_atendimento.sql`, `009_pedidos.sql`, `010_retiradas.sql`, `011_suporte.sql`, `012_avisos.sql`, `013_feira_direta.sql`, `014_resultados_operacao.sql`, `015_versoes_mecanismos.sql` e `016_gestao_ofertas.sql`, nessa ordem.
- Base existente — confira os registros e as somas de `agb_migracao`, o esquema e os backups. Aplique em ordem somente as migrações faltantes. Se 001 a 015 já estiverem aplicadas e conferidas, importe só 016. Se houver divergência, não prossiga.
- Não importe scripts da sonda ou cargas fictícias. A versão 003 não libera ofertas existentes.

```sql
SELECT id, LOWER(HEX(sha256)), aplicada_utc FROM agb_migracao ORDER BY id;
SELECT COUNT(*) AS liberadas FROM agb_publicacao WHERE liberada = 1;
```

Confira os quinze IDs e compare cada hash com o valor de UNHEX no fim do SQL correspondente. O hash interno cobre o corpo anterior a `-- REGISTRO`. Na primeira instalação deve haver zero liberações.

Crie um usuário de aplicação exclusivo com SELECT em `agb_publicacao`, `agb_oferta_revisao`, `agb_oferta`, `agb_lote`, `agb_produto` e `agb_banca`. Sem permissão de escrita ou acesso à memória de cálculos. Se o painel não oferecer essa granularidade, peça ao provedor o ajuste. Acrescente as leituras da E04 indicadas em CATALOGO.md e conceda escrita somente para as tabelas analíticas indicadas em COMPARACOES.md e FEIRA.md. Configure também a coleção pessoal conforme FEIRA.md e os privilégios de contas em ATENDIMENTO.md, PEDIDOS.md, RETIRADAS.md, SUPORTE.md, AVISOS.md, FEIRA-DIRETA.md, OPERACAO.md e MECANISMOS.md. A feira precisa também da leitura do bloqueio de lote conforme SUPORTE.md. Nunca use o operador de migrações no site.

## 4. Separar os dois destinos

- **Privado** — em uma pasta nova `agrobanc_privado/`, fora das raízes de todos os sites, extraia `agrobanc_privado.zip` e retire o ZIP. Confira as subpastas Feira, Nucleo, Persistencia, Contas, Catalogo, Suporte, Avisos e Http. Copie `Feira/config.exemplo.php` para `Feira/config.php` e preencha no cPanel os dados da conta de leitura. Para autenticação, configure também `Contas/config.php` conforme [CONTAS.md](CONTAS.md). Em atualizações preserve ambos os arquivos locais. Restrinja a leitura ao usuário do PHP.
- **Público** — extraia `raiz-www.zip` diretamente na pasta do domínio e retire o ZIP. Os únicos arquivos da aplicação na raiz são `index.php`, `interface.php`, `rede.js`, `ligacao.php`, `feira.css`, `feira-fundo.webp`, `feira.js`, `conta.php`, `conta.css`, `conta.js`, `acesso.php`, `bancas.js`, `bancas.css`, `loja.php`, `foto.php`, `feira.php`, `pessoal.js`, `atendimento.php`, `atendimento.js`, `atendimento.css`, `pedido.php`, `pedido.js`, `termos.js`, `retorno.js`, `suporte.php`, `suporte.js`, `avisos.php`, `avisos.js`, `publicar.php`, `publicar.js`, `mecanismos.php` e `mecanismos.js`. A ligação padrão pressupõe pastas irmãs. Se necessário, altere somente o caminho de retorno de `ligacao.php` para o caminho absoluto privado. Nunca grave dados de login na área pública.
- **No PC** — mantenha SQL, manuais, ZIPs, inventários e backups. O painel dispensa terminal, instalador de dependências e serviço residente. Configure a rotina em Tarefas Cron ou execute pelo painel de suporte conforme AVISOS.md.

## 5. Conferir e reverter

Com o acesso ainda restrito, confira `https://www.agrobanc.com.br/` no celular e no PC. É esperado ver a feira sem ofertas em uma base nova. O catálogo depende de publicações autorizadas, com preço, revisão, estoque e retirada válidos. Teste também o acesso por **Minha conta** conforme CONTAS.md. Cadastre e habilite as primeiras bancas e ofertas segundo CATALOGO.md. Após uma publicação válida, compare produto, quantidade, preço por referência, data e economia com o registro da banca. Verifique a busca, a ordenação e o estado sem resultados.

Em caso de 503, anote apenas a referência da tela. Verifique a ligação, o PHP, as permissões e o banco. Se houver listagem, download de PHP, erro de certificado ou acesso indevido, mantenha a restrição. O titular decide quando liberar a consulta.

Para retornar, mantenha o acesso restrito e recupere o par de diretórios anterior e a configuração compatível de cópia protegida. Evite restaurar a listagem insegura. Ao retornar da 012, interrompa a rotina de avisos. Para retornar da 011, confira os lotes e protocolos ativos conforme [SUPORTE.md](SUPORTE.md). Invalide sessões e links da versão retirada antes de reativar contas. Preserve os registros e não remova tabelas. DDL pode ser parcial em caso de falha. Isole a base afetada, restaure uma exportação em outra base vazia e confira as contagens, versões e dados posteriores antes de religar.
