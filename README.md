# Agrobanc 2027 · Fundação E00 e E01

**As melhores ofertas reunidas num só lugar!**

Entrega local de engenharia para revisão. O único fluxo web entregue é o diagnóstico temporário E01.1. O aceite na conta SuperDomínios depende do titular. Não instalar em produção.

## Homologação sem terminal

Extraia o kit no PC. Comece por [instalação](docs/INSTALACAO.md), [conferência em dois aparelhos](docs/TESTES.md) e [retirada](docs/REVERSAO.md). Abra INICIO.html localmente para gerar uma chave. A entrega em `entrega/` separa os cinco arquivos web, o código privado sem configuração real e o SQL. O PDF original descreve apenas o ensaio anterior. Para esta rodada prevalecem estes três manuais.

## Desenvolvimento e reprodução

O checkout existente é suficiente. Não crie outra raiz Agrobanc_Codex. O projeto usa PHP nativo 8.3+ de 64 bits com sessões, JSON, PDO MySQL e MySQL 8.4. Sem dependências PHP/JS externas. Os testes usam Linux, usuário comum, PHP CLI e CGI compatíveis, ext-zip, tokenizer, OpenSSL, mysqld 8.4, lighttpd com mod_cgi e mod_openssl e o comando openssl. A opção de navegador usa Chromium com sandbox funcional, ChromeDriver da mesma versão, certutil e ext-curl. As ferramentas de teste ficam fora da hospedagem.

Execute na raiz com binários no PATH. Se necessário, defina MYSQL_BASE como a pasta que contém share/mysql e LIGHTTPD_MOD como a dos módulos do lighttpd. Os padrões são /usr e /usr/lib/lighttpd. A sessão de nuvem usada nesta rodada tem ativação temporária por `source /tmp/agb/ativar` enquanto o diretório existir. As versões de referência constam em testes/laboratorio.lock.json.

```sh
php ferramentas/verificar_plano.php
php ferramentas/revisar.php --fixado --navegador
```

A revisão confere extensões, formatação, sintaxe, chamadas de risco, plano, hashes e pacotes. Recria os artefatos por lista positiva. Use uma cópia de trabalho limpa e preserve entregas anteriores fora de entrega/. O laboratório extrai os pacotes em pasta temporária, cria chaves aleatórias, CA local, banco novo por socket privado sem TCP e servidor CGI de loopback. Importa o SQL, testa integridade e privilégios, executa chamadas reais e encerra os processos. A opção de navegador valida o DOM e o ciclo em três larguras. Não há necessidade de preencher config.php ou iniciar serviço permanente. Em PC com acesso a arquivos locais, acrescente --gerador ao teste com navegador para conferir INICIO.html. Nenhum caminho de banco preexistente é aceito pelo executor.

- `php ferramentas/revisar.php` executa a mesma base sem navegador e permite versões compatíveis para qualificação. `--fixado` exige a referência exata.
- `php testes/unidade.php` roda sem servidor. `php ferramentas/pacotes.php` recompõe os ZIPs e manifestos. Em entrega/, `sha256sum -c SHA256.txt` confere o conjunto local.
- A CI em .github/workflows/e01.yml executa a revisão principal em Linux. Sem o caderno privado, `--sem-caderno` informa a ausência e mantém os testes de código. Antes de liberar, o titular precisa da verificação integral na cópia privada. Configure a verificação obrigatória de integração somente após autorizar a publicação do repositório. Não houve execução no GitHub.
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

Consulte [andamento](docs/ANDAMENTO.md), [matriz por ID](docs/MATRIZ.md), [contratos](docs/CONTRATO-E01.md) e [ambiente](docs/AMBIENTE.md). Aguardar a conferência do titular antes de qualquer avanço.
