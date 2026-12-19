# E03 · Minha conta

A feira continua pública. A área Minha conta usa HTTPS na mesma origem, PHP nativo, MySQL por PDO e JavaScript no navegador. A sessão permite atuar como comprador ou mudar para uma banca previamente vinculada. O titular da banca pode alterar o nome. O cadastro atual abre a banca pessoal e inicia a sessão no dispositivo. Os papéis administrativos seguem a autorização deste guia. [Acesso e publicação](FEIRA-DIRETA.md)

## Instalação consolidada pelo cPanel

1. Siga [WWW.md](WWW.md). Restrinja a raiz até concluir os testes, inclusive no domínio sem www. Para a versão atual, use a sequência consolidada no guia do domínio. A parte de contas usa `004_contas.sql`. A migração 004 cria nove tabelas sem carregar contas ou senhas. Preserve uma exportação antes de importar e pare em qualquer erro.
2. Confirme PHP web 8.3+ de 64 bits, sessões com diretório privado, PDO MySQL, JSON, OpenSSL, hash Argon2id, random_bytes, e-mail de saída via mail() e memória suficiente. Valide cotas, entrega e autenticação do remetente com o provedor. O laboratório usa caixa isolada. O envio aceito pelo PHP não comprova entrega no destinatário.
3. Preserve `Feira/config.php`. Em `agrobanc_privado/Contas/`, copie `config.exemplo.php` para `config.php` e configure a segunda conexão com usuário próprio. Use o mesmo banco do catálogo. Informe o host exato em `dominio`, sem caminho ou protocolo. Use `www.agrobanc.com.br` para a instalação principal. O remetente é uma caixa autorizada pelo provedor. Gere no gerenciador de senhas um segredo de 64 caracteres aleatórios de 0 a 9 e a a f. Use um segredo por ambiente. Não envie os arquivos de configuração ao GitHub.
4. Comece com `chaves` desativado. Confirme o certificado, a origem canônica, os requisitos do verificador e a política de permissões do navegador. Para o ensaio restrito, defina `chaves` como `true`. A administração depende de senha e da chave específica aprovada. Se houver falha de compatibilidade, mantenha `false`. O fluxo de senha e recuperação permanece disponível. Uma chave de outro domínio não é reutilizável.
5. Instale os arquivos públicos do ZIP, incluindo `conta.php`, `acesso.php`, `conta.css` e `conta.js`. Preserve o caminho privado de `ligacao.php`. O verificador, os arquivos de configuração e os scripts SQL ficam fora de todas as raízes web.

### Atualizar a tela de entrada

Se a página ficar em **Consultando sua sessão…**, confira se `conta.php`, `conta.js` e `rede.js` da mesma entrega estão na raiz pública. Envie os scripts antes de substituir `conta.php`. O ZIP de atualização da entrada inclui as dependências públicas da tela. Faça uma cópia dos arquivos que for substituir para poder restaurá-los. Preserve `acesso.php`, `ligacao.php` e as configurações privadas. A atualização dispensa SQL.

Abra `conta.php` pelo endereço HTTPS da instalação. Confira que o formulário aparece em uma janela anônima e que o login funciona com uma conta de homologação. Em seguida, abra novamente Minha conta na mesma janela para conferir a sessão e teste a entrada pelo link da bandeirinha. Se a página mostrar uma falha, anote a mensagem e a referência pública, se houver.

### Permissões do usuário MySQL de contas

O operador de migrações concede somente as permissões abaixo. A conexão de leitura do catálogo permanece separada. Se o painel não permitir permissões por tabela e coluna, solicite ao provedor. Não use o usuário administrativo no PHP.

Tabela | Permissões
---|---
agb_conta | SELECT, INSERT, UPDATE de nome, senha e geracao
agb_codigo | SELECT, INSERT, DELETE
agb_dispositivo | SELECT, INSERT, UPDATE
agb_chave | SELECT, INSERT, UPDATE de uso, revogada e contador
agb_membro | SELECT
agb_banca | SELECT, UPDATE de nome
agb_operador | SELECT, UPDATE de revogado
agb_limite | SELECT, INSERT, UPDATE
agb_evento_acesso | INSERT e SELECT, sem edição ou remoção
agb_direito | SELECT, INSERT, UPDATE

## Cadastro e recuperação

O e-mail é normalizado em minúsculas e possui índice único. O titular escolhe nome e senha após receber o link de verificação. A senha aceita de 12 a 128 caracteres. O PHP usa Argon2id, 32 MiB, três iterações e uma via, com atualização do hash no login. Meça o custo no plano contratado. A resposta à solicitação do link é genérica. Os códigos têm 256 bits aleatórios e só o resumo fica no banco. Um novo link da mesma finalidade substitui o anterior. A validade é de 15 minutos.

O código chega no fragmento do link. A página retira o fragmento do histórico e transmite o código apenas no corpo da confirmação. Não recarregue a página antes de concluir. Abra o link sem sessão iniciada. A confirmação do cadastro já abre a conta e cria a banca pessoal. Se necessário, saia e abra o link original novamente. A recuperação encerra todas as sessões e revoga todas as chaves. A administração fica bloqueada até uma nova aprovação privada. A remoção de uma chave encerra as outras sessões. A senha e o contato verificado continuam disponíveis.

## Operação e autorização D01

Os vínculos são lidos novamente no servidor. Em `agb_membro`, apenas um operador privado autorizado pode vincular a conta verificada à banca após conferir a titularidade. Os papéis são titular ou atendente. O atendente só consulta. A remoção do vínculo elimina o acesso mesmo com a sessão aberta. A instalação atual permite publicar pela banca pessoal e mantém controles de suspensão. Confira o procedimento e os privilégios adicionais em [CATALOGO.md](CATALOGO.md).

Para o primeiro operador, valide identidade, justificativa, prazo e aprovação por canal independente. Solicite que a pessoa verifique sua conta e cadastre a chave pessoal em **Chaves de acesso**, pelo endereço **conta.php?seguranca=1**. Confira o ID opaco da conta em `agb_conta` e o identificador da chave listado em Minha conta. No phpMyAdmin, use uma cópia privada de [autorizar_operador.sql](../banco/operacao/autorizar_operador.sql) do repositório. Preencha os quatro valores locais, incluindo papel e protocolo de aprovação com 24 dígitos hexadecimais. O script é separado das migrações e deve retornar uma autorização. Não contém senha inicial. O acesso inicial expira em 30 minutos, exige senha pessoal e chave aprovada e registra o protocolo. O operador privado deve guardar no controle de acesso quem concedeu essa autorização. Não publique o script preenchido. Para renovar ou reaprová-lo, repita o procedimento após nova revisão, com outro protocolo. A autorização anterior expira na troca de versão e a pessoa precisa comprovar os dois fatores novamente.

O segundo fator vale por cinco minutos na sessão renovada. O servidor confere novamente função, chave, validade e revogação em cada ação. A interface de acessos permite revogar outros operadores. A auditoria consulta até 100 eventos recentes. Privacidade permite responder a solicitações de outra conta e registrar justificativa. Suporte e moderação têm escopos próprios. A moderação administra categorias, regiões e perfis de bancas na E04. O atendimento de pedidos e o suporte operacional chegam nas próximas etapas.

## Verificador e testes

A pasta privada Contas/WebAuthn contém o recorte PHP de [lbuchs/WebAuthn v2.2.0](https://github.com/lbuchs/WebAuthn/tree/20adb4a240c3997bd8cac7dc4dde38ab0bea0ed1), licença MIT incluída. Sem instalação de dependências na hospedagem. As alterações locais fixam os caminhos de inclusão, limitam a profundidade CBOR, rejeitam chaves repetidas e retiram serialização PHP, serviço remoto de metadados e formatos de atestado fora de `none`. Os hashes estão em SHA256-WebAuthn.txt. Antes de atualizar, revisar as diferenças, licença e boletins de segurança e repetir o laboratório.

A integração exige origem HTTPS exata, RP ID específico do host, credencial identificável, presença e verificação de usuário. O desafio de 90 segundos é descartado na tentativa e vinculado a operação, sessão e conta quando conhecida. O servidor verifica assinatura, vínculo e contador. Para chaves sincronizáveis preserva o maior contador observado sem exigir crescimento estrito entre dispositivos. A verificação local cabe ao aparelho. O servidor não identifica a modalidade usada nem recebe biometria.

No laboratório configurado conforme o README, execute `php ferramentas/revisar.php --sem-caderno --fixado --navegador`. Com o binário 8.0.37 selecionado, repita `php testes/laboratorio.php --mysql-8037 --fixado --navegador`. A suíte cria uma caixa de e-mail descartável, certificado local e autenticadores virtuais. A CI sem navegador cobre o contrato HTTP e as permissões MySQL.

Com o domínio restrito, valide no PC e no celular o cadastro, link usado e vencido, reenvio, saída, recuperação, revogação entre aparelhos e bloqueio entre bancas. Teste registro, entrada e remoção de duas chaves, cancelamento, navegador sem suporte e retorno à senha. Em aparelho compatível, teste rosto e uma alternativa como PIN. Registre somente modelo, sistema, navegador, horário, resultado e referência pública. Não envie foto, dados biométricos, links de uso único, códigos, cookies, senhas ou chaves.

## Proteção de dados e incidentes

Antes de receber dados reais, o titular deve validar responsáveis, base legal por finalidade, canal alternativo para quem perdeu acesso, operadores de hospedagem e correio, retenção e procedimento de descarte. O aviso inicial e o protocolo autenticado de direitos estão em Minha conta. A resposta fica disponível ao titular. Uma solicitação de exclusão exige análise humana e não executa exclusão automática.

Dados | Finalidade e acesso | Retenção proposta para validação
---|---|---
Nome, e-mail, hash da senha | Identificação e recuperação, serviço de contas e operador de e-mail para o envio | Relação ativa e prazo justificado após encerramento
Código e sessão | Provar controle do contato e autenticação | Código válido por 15 minutos. Sessão PHP com até 30 minutos sem uso e 12 horas no total. Dispositivo lembrado por até 90 dias sem uso
Chave pública e metadados | Conferir acesso e revogação | Até revogação e período necessário para evitar reutilização
Limites e auditoria | Prevenção de abuso, apuração e trilha restrita | Limites por janela de 15 minutos. Revisar diariamente e eliminar janelas vencidas após a janela de investigação
Protocolo, justificativa e resposta | Atendimento de direitos por titular e operador de privacidade | Até conclusão e prazo legal validado

A expiração lógica não remove os dados. A limpeza física depende de rotina aprovada pelo responsável. O acesso web não pode apagar a auditoria. Registros não incluem senha, conteúdo de e-mail, sessão ou token. Os contadores usam referências com HMAC, com limites por endereço, operação ou conta. Por 15 minutos são admitidos três envios por finalidade e contato, oito tentativas de entrada por e-mail, 35 por IP, 20 reautenticações por conta e 300 requisições totais por IP. Valide o endereço remoto entregue pelo provedor e os limites em redes compartilhadas. Ainda não há publicação de oferta por esta API.

Em incidente, restrinja o diretório, preserve registros por horário e referência, identifique recursos e afetados, revogue sessões e chaves comprometidas e invalide os códigos pendentes. Substitua credenciais eventualmente expostas. Registre análise, decisão sobre comunicações e autorização de retorno. Confirme a contenção por nova tentativa de acesso com a sessão revogada. A avaliação de comunicação à ANPD e aos titulares cabe aos responsáveis. Para reverter, mantenha a raiz fechada, recupere os arquivos anteriores compatíveis, preserve a base e exporte a auditoria com acesso restrito. Não remova tabelas nem restaure sobre dados posteriores.
