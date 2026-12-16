# Agrobanc 2027 · Feira e núcleo de decisões

**As melhores ofertas reunidas num só lugar!**

## Domínio principal

A [instalação da feira](docs/WWW.md) usa PHP, MySQL e dois ZIPs separados no artefato **agrobanc-www** do GitHub Actions da main. Não extraia o repositório no diretório público. A consulta lista apenas ofertas autorizadas e permite busca por produto, filtro por dia e comparação de preços. Pedidos permanecem para a etapa comercial.

A [E03](docs/CONTAS.md) implementa a área **Minha conta** com verificação, recuperação, sessões e autorização por recurso. As chaves de acesso ficam desativadas no modelo de configuração até a validação do ambiente.

O [núcleo E02](docs/NUCLEO.md) calcula no servidor. Execute `php ferramentas/simular.php` no laboratório para conferir os cenários JSON. O pacote da feira é independente da sonda E01 abaixo.

A [E04](docs/CATALOGO.md) conecta a feira às bancas habilitadas, às revisões publicadas e ao saldo compartilhado do lote. O GitHub gera os dados fictícios em um artefato separado para ensaio.

A [E05](docs/COMPARACOES.md) acrescenta filtros por região e quantidade, pares reproduzíveis e auditoria por identificador. O valor por unidade e o custo dos pacotes necessários aparecem separadamente.

## Homologação sem terminal

1. O Codex desenvolve e testa em uma branch e abre um Pull Request para `main`. O titular revisa os arquivos, o resultado dos testes e as instruções antes de fazer o merge.
2. Após o merge, escolha `main` no GitHub, clique em **Code → Download ZIP** e extraia no PC. Confira o identificador da versão aprovada. A hospedagem é atualizada manualmente pelo titular.
3. Siga o [manual de instalação](docs/INSTALACAO.md). O ZIP do GitHub já contém `banco/`, `privado/`, `publico/` e o gerador local `INICIO.html`. Nunca envie o projeto inteiro para o servidor.
4. Faça a [conferência em dois aparelhos](docs/TESTES.md) e a [retirada](docs/REVERSAO.md). O merge e o aceite na hospedagem são decisões separadas.

O MySQL 8.4 permanece como referência. O diagnóstico também reconhece MySQL Community Server 8.0.37 (GPL) para este ensaio. Consulte o provedor sobre suporte, correções de segurança e atualização antes de qualquer uso em produção.

## Desenvolvimento e reprodução

O checkout existente é suficiente. Não crie outra raiz Agrobanc_Codex. O projeto usa PHP nativo 8.3+ de 64 bits com sessões, JSON, PDO MySQL e MySQL 8.4. Sem dependências PHP/JS externas. Os testes usam Linux, usuário comum, PHP CLI e CGI compatíveis, ext-zip, tokenizer, OpenSSL, mysqld 8.4, lighttpd com mod_cgi e mod_openssl e o comando openssl. A opção de navegador usa Chromium com sandbox funcional, ChromeDriver da mesma versão, certutil e ext-curl. As ferramentas de teste ficam fora da hospedagem.

Execute na raiz com binários no PATH. Se necessário, defina MYSQL_BASE como a pasta que contém share/mysql e LIGHTTPD_MOD como a dos módulos do lighttpd. Os padrões são /usr e /usr/lib/lighttpd. As versões de referência constam em testes/laboratorio.lock.json.

```sh
php ferramentas/verificar_plano.php
php ferramentas/revisar.php --fixado --navegador
```

Em uma cópia pública sem o caderno, use `php ferramentas/revisar.php --sem-caderno`. Para repetir a integração com os mesmos pacotes e o binário 8.0.37 no PATH, ajuste MYSQL_BASE para a instalação correspondente e execute `php testes/laboratorio.php --mysql-8037`. A opção exige exatamente a edição ensaiada. A CI extrai o servidor da imagem oficial fixada por digest e usa apenas um socket local. Essa preparação serve exclusivamente ao laboratório.

A revisão confere extensões, formatação, sintaxe, chamadas de risco, plano, hashes e pacotes. Recria os artefatos por lista positiva. Use uma cópia de trabalho limpa e preserve entregas anteriores fora de entrega/. O laboratório extrai os pacotes em pasta temporária, cria chaves aleatórias, CA local, banco novo por socket privado sem TCP e servidor CGI de loopback. Importa o SQL, testa integridade e privilégios, executa chamadas reais e encerra os processos. A opção de navegador valida o DOM e o ciclo em três larguras. Não há necessidade de preencher config.php ou iniciar serviço permanente. Em PC com acesso a arquivos locais, acrescente --gerador ao teste com navegador para conferir INICIO.html. Nenhum caminho de banco preexistente é aceito pelo executor.

- `php ferramentas/revisar.php` executa a mesma base sem navegador e permite versões compatíveis para qualificação. `--fixado` exige a referência exata.
- `php testes/unidade.php` roda sem servidor. `php ferramentas/pacotes.php` recompõe os ZIPs e manifestos. Em entrega/, `sha256sum -c SHA256.txt` confere o conjunto local.
- A CI em .github/workflows/e01.yml executa a revisão principal em Linux. Sem o caderno privado, `--sem-caderno` informa a ausência e mantém os testes de código. Antes de liberar, o titular precisa da verificação integral na cópia privada. O fluxo testa os mesmos pacotes nas duas versões. Ao alterar arquivos de instalação, atualize `docs/SHA256-E01.txt` a partir da raiz com `git ls-files -z -- banco privado publico INICIO.html | xargs -0 sha256sum > docs/SHA256-E01.txt` após revisar a lista.
- Por precaução, plano/, progresso.json, referências, decisões de negócio e entregas estão no disco e ignorados pelo Git. Mantenha cópia privada desses arquivos. Em checkout sem caderno, restaure-os localmente do arquivo de revisão antes do verificador integral. Nunca use git add forçado para publicar documentos ou dados privados.

## Mapa

Pasta | Responsabilidade
---|---
publico | HTML5, CSS, JS, ligação e entrada JSON
privado | Inicialização, configuração, controles, domínio, contratos, PDO e auditoria
banco | Sonda original, duas migrações, dados de ensaio e conferência
docs | Arquitetura, decisões, ambiente, contratos, operação, ameaças e evidências
plano e referencias | Planejamento original e anexos privados
ferramentas e testes | Revisão, montagem e laboratório descartável
entrega | Arquivos por destino, inventário, manuais e SHA-256

Consulte o [contrato da sonda](docs/CONTRATO-E01.md). O andamento, a matriz de requisitos e as referências de negócio ficam na cópia privada do titular.
