# E01 · Aceite manual em celular e PC

Use a mesma instalação isolada em dois aparelhos físicos. Deixe o phpMyAdmin aberto no PC. Anote data, navegador e versão do PHP web e do MySQL sem dados de acesso. Abra o endereço HTTPS autorizado com `/index.php` nos dois aparelhos. Confirme a marca, E01.1 e o formulário legível. Use zoom, teclado no PC e giro de tela no celular. Confira se a página permite concluir o teste sem cortes.

1. Em cada aparelho, informe a chave temporária e escolha **Verificar agora**. Confira FEIRA-01 e oito resultados OK. Use **Copiar resultado sem senhas** após cada leitura. Se o navegador bloquear a cópia, selecione o resumo. Guarde as referências de requisição.
2. No phpMyAdmin, confira o nome da base de ensaio, importe **somente** `02_trocar.sql`. A primeira execução altera uma linha. Sem reenviar código nem recarregar a página, toque em **Verificar de novo** no celular e no PC. Ambos devem mostrar FEIRA-02 e oito resultados OK.
3. Importe **somente** `03_restaurar.sql`. Repita **Verificar de novo** em ambos. Espere FEIRA-01 e os oito resultados. Confira com `conferir.sql` que há apenas uma linha técnica. Nenhuma linha ensaio deve permanecer. Uma repetição de 02 ou 03 no destino altera zero linhas.
4. Escolha **Encerrar** em cada navegador. Aguarde “Sessão encerrada.” e o retorno ao formulário. Se passar de cinco minutos sem atividade ou dez minutos desde a entrada, autentique novamente. Após 48 h da configuração, gere outra chave privada para um novo ensaio.
5. Retire a sonda conforme REVERSAO.md. Se algo falhar, registre passo, horário, referência e mensagem pública. Não envie configuração, cookies, cabeçalhos, endereço privado, dumps ou chaves.

Indicador | Evidência esperada
---|---
HTTPS e sessão | Segunda chamada autorizada com cookie seguro
PHP | 8.3+ de 64 bits
PDO MySQL | Driver ativo no PHP web
Conexão | Usuário limitado acessa a base selecionada
Banco | MySQL 8.4.x ou MySQL Community Server 8.0.37 (GPL). Conferir a versão completa no phpMyAdmin e o aviso de suporte da série 8.0.
Tabela de teste | InnoDB
Leitura do marcador | Consulta preparada com o valor atual
Gravação e reversão | Acentos e caractere de quatro bytes lidos, linha temporária desfeita

Dispositivo | Data e navegador | 01 e 8/8 | 02 e 8/8 | 01 e 8/8 | Layout e encerramento
---|---|---|---|---|---
PC | pendente | — | — | — | —
Celular | pendente | — | — | — | —

**Limite do teste.** O resultado 8/8 mede a compatibilidade do ensaio. Para a versão 8.0.37, confirme separadamente com o provedor a cobertura de correções de segurança e a atualização para uma versão com suporte.

**Critério conjunto.** Exigir todas as células confirmadas, versões e hashes verificados, sete tabelas, usuário limitado, isolamento das raízes, configuração e logs privados, retorno limpo e retirada registrada. Faltou um requisito, mantenha o aceite pendente. Extensões de fotos são informativas nesta etapa. O ensaio não autoriza operação comercial ou publicação.
