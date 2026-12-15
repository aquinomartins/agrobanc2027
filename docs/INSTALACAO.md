# Agrobanc 2027 · E01 · Instalação de homologação na SuperDomínios

Destinatário da entrega | Titular da conta, com acesso ao painel e ao phpMyAdmin
---|---
Escopo | Sonda E01.1 revisada e fundação E01 em banco novo. Sem uso comercial.
Endereço | Confirmar com o titular. `homolog.agrobanc.com.br` é uma possibilidade.
Proibido | Instalar no domínio de produção, enviar o projeto inteiro, reutilizar o banco ou as credenciais de outro ambiente.

## 1. Antes do envio

1. No PC, extraia o kit localmente. Confira os três ZIPs, o exemplo, o gerador e os manuais usando `SHA256.txt` e um verificador SHA-256 local. No Windows, o comando opcional `Get-FileHash .\publico-E01.zip -Algorithm SHA256` também calcula a soma. Compare todos os 64 caracteres. Abra `INVENTARIO.txt` para conferir os nomes e hashes internos antes das personalizações. Pare se houver diferença.
2. No painel da hospedagem, identifique a raiz web **exclusiva** do subdomínio autorizado. Confirme DNS já propagado, HTTPS válido, PHP web 8.3+ de 64 bits, sessões, PDO MySQL, acesso de leitura pelo PHP e logs fora da web. Confirme se o seletor de PHP afetaria outros sites. Restrinja o subdomínio no painel. Se o endereço ou certificado estiver pendente, aguarde. Não altere DNS nem o site atual.
3. Identifique o caminho absoluto de uma pasta privada vazia fora de **todas** as raízes web, inclusive aliases, outros sites e subdomínios. Confirme permissões e `open_basedir` com o suporte. Não confie em ocultar o nome da pasta. Sem isolamento ou PHP funcional, pare antes de informar dados de acesso.
4. Preserve cópia protegida dos arquivos, configuração e exportação SQL anteriores fora da web. Use destinos novos. Em Banco de dados, crie base vazia exclusiva de homologação e usuário local próprio com senha aleatória. Confira produto e versão com `SELECT VERSION(), @@version_comment;`. A referência é MySQL 8.4. Outra versão exige qualificação. Se for MariaDB, solicite MySQL ao provedor. Não abra acesso externo.

## 2. Banco pelo phpMyAdmin

Extraia `banco-E01.zip` no PC. Não envie esse ZIP nem SQL à web. Entre com o operador de migração da base de teste (CREATE, REFERENCES, INSERT, SELECT e UPDATE). Selecione a base pelo nome completo. Na aba **Importar**, UTF-8, execute um arquivo por vez nesta ordem, conferindo cada resultado.

Ordem | Arquivo | Evidência
---|---|---
1 | `01_instalar.sql` | Tabela técnica com exatamente uma linha, marcador FEIRA-01
2 | `migracoes/001_fundacao.sql` | Controle de versão, banca, produto e lote
3 | `migracoes/002_revisoes.sql` | Oferta e revisão de oferta
4 | `teste/01_ficticios.sql` | Apenas neste ensaio limpo. Duas bancas fictícias e uma revisão
5 | `conferir.sql` | IDs 001 e 002, sete tabelas InnoDB utf8mb4, FEIRA-01 e uma linha de açaí com 1000 g e 2300 centavos

Compare cada SHA do registro com o literal UNHEX ao fim da respectiva migração. O inventário cobre o arquivo inteiro. Guarde o resultado sem segredos. Reserve `02_trocar.sql` e `03_restaurar.sql` para o teste nos aparelhos. Não execute por ordem alfabética. Uma colisão de tabela ou erro de importação exige parar e seguir REVERSAO.md. DDL pode confirmar alterações parciais.

A aplicação só requer SELECT e INSERT em `agb_e01_verificacao`. Configure o usuário da sonda separadamente da conta de importação. Se o painel limitar a granularidade, peça suporte e mantenha pendente a revisão de acesso. Nunca use o administrador do banco na aplicação.

## 3. Destinos dos arquivos

- **Pasta privada**. Extraia `privado-E01.zip` fora da web, no destino confirmado. No primeiro nível ficam `config.exemplo.php`, `Diagnostico.php`, `iniciar.php` e as pastas Acesso, Aplicacao, Auditoria, Configuracao, Dominio, Http, Nucleo e Persistencia. Preserve todas as subpastas e maiúsculas. Se usar o extrator do painel, remova o ZIP enviado. A cópia avulsa do exemplo é idêntica à do ZIP.
- **Somente no PC**. Abra `INICIO.html` como arquivo local e clique em **Gerar chave de teste**. São 48 caracteres hexadecimais aleatórios. Proteja a chave durante o ensaio. Não envie capturas, senhas ou a chave ao suporte ou ao chat.
- **Configuração privada**. No gerenciador de arquivos, copie o exemplo para `config.php` na mesma pasta privada sem substituir arquivos anteriores. Deixe `ambiente` como `homologacao`. Em `dominio`, informe apenas o host autorizado em minúsculas, sem protocolo, barra ou porta padrão. Preencha `chave`, `servidor`, `porta` numérica, `banco`, `usuario` e `senha` do usuário limitado. Confirme nomes completos com prefixos. Use localhost só se indicado pelo painel para o socket local. Em texto PHP entre aspas simples, duplique cada barra invertida e preceda cada apóstrofo com uma barra invertida. Salve UTF-8 sem BOM, permissões mínimas de leitura. A janela de 48 h começa na modificação do arquivo. Renove sempre com chave nova.
- **Raiz web exclusiva de homologação**. Extraia `publico-E01.zip` no PC. Envie somente `index.php`, `verificar.php`, `ligacao.php`, `estilo.css` e `teste.js` diretamente à raiz. Não crie outra pasta publico. Edite somente o retorno em `ligacao.php` para o caminho privado absoluto confirmado. Mantenha as aspas e o ponto e vírgula. A expressão relativa original só serve para pastas irmãs isoladas. Nunca inclua senhas ou a chave nesse arquivo.
- **Ficam no PC**. Manuais, INICIO.html, inventário, somas, backups, SQL, ZIPs e materiais de engenharia. Após personalizar, registre que apenas ligacao.php mudou e config.php foi criado fora da web. Não compartilhe o caminho privado.

## 4. Conferência

Abra o endereço HTTPS autorizado com `/index.php`. Se houver download de PHP, exposição de código, redirecionamento inesperado ou falha de certificado, interrompa e retire a sonda. Siga TESTES.md e REVERSAO.md. A aprovação exige evidência do titular.
