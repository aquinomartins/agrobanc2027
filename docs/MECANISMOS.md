# E09.1 · Versões do simulador de mecanismos

Esta entrega abre a gestão de versões em uma instalação dedicada de homologação. **Minha conta → Administração → Mecanismos em homologação** mostra o pacote vigente, versões recentes, ensaios e histórico. O simulador usa D05 para ordenar três ofertas fictícias e D08 para calcular um benefício com verba fictícia. A seleção pública, o aceite de pedidos e o orçamento de compras usam as políticas comerciais já instaladas na feira.

## Papéis e fluxo

| Função administrativa | Etapa no painel |
| --- | --- |
| `mecanismo_autor` | Cria versão imutável com teto de antecipação, bônus fictício e validade de 1 a 30 dias a partir da criação. |
| `mecanismo_analista` | Registra o ensaio reproduzível de D05 e D08. A revisão pode comparar a candidatura com o teto de 5% e bônus zero. |
| `mecanismo_aprovador` | Aprova o conteúdo ensaiado e registra parecer. A mesma conta que criou a versão é recusada, inclusive se mudar de função. |
| `mecanismo_operador` | Ativa o pacote aprovado, pausa a versão ou restaura a anterior com justificativa. Para ativar ou restaurar, use uma conta diferente do autor e do aprovador. |
| `auditoria` | Consulta o histórico e reproduz a decisão D13 pelo identificador. |

A chave de acesso é exigida na elevação administrativa. O servidor vincula o parecer ao resumo da versão, ao ensaio e à identidade que aprovou. Qualquer alteração de parâmetro no fluxo cria uma nova versão e exige novo ensaio e parecer. A ativação, o registro da decisão e a revisão do ponteiro são gravados na mesma transação. Uma tentativa com revisão antiga recebe conflito. Uma versão vencida deixa de ser usada no simulador. A pausa volta à referência, e a reversão segue para o pacote anterior quando sua vigência e integridade permitem. Um pacote adulterado bloqueia a simulação até revisão do histórico.

## Instalação manual

1. Use uma instalação de homologação com banco próprio. Faça backup e aplique `015_versoes_mecanismos.sql` após a migração 014 no phpMyAdmin. Confira o ID 015 em `agb_migracao` e o manifesto de entrega.
2. Para a conexão de **Contas**, acrescente as concessões abaixo. Preserve as concessões anteriores. O operador de migrações aplica o SQL. Os quatro papéis de mecanismos são concedidos pelo titular a contas com chaves válidas usando a versão atual de `banco/operacao/autorizar_operador.sql` em uma cópia privada.
3. Após o merge, use os dois ZIPs de `agrobanc-www`. Na raiz web, os arquivos desta entrega são `mecanismos.php`, `mecanismos.js`, `conta.js` e `atendimento.css`. Na pasta privada, adicione `Mecanismos/Modulo.php`, `Mecanismos/Ensaio.php` e `Nucleo/GestaoPolitica.php`, e atualize `Nucleo/carregar.php`, `Nucleo/Motor.php`, `Nucleo/Acesso.php` e `Contas/Servico.php`. Preserve as configurações locais e `ligacao.php`.
4. No `Contas/config.php` da homologação, adicione `'mecanismos_homologacao' => true` depois de conferir o domínio, o banco exclusivo e a elevação por chave. O modelo vem com a opção desativada.

| Tabela | Concessões adicionais da conexão de Contas |
| --- | --- |
| `agb_mecanismo_versao` | `SELECT`, `INSERT`, `UPDATE (analista,ensaio,aprovador,assinatura,parecer)` |
| `agb_mecanismo_vigente` | `SELECT`, `UPDATE (ativa,anterior,revisao)` |
| `agb_mecanismo_evento` | `SELECT`, `INSERT` |

## Ensaio e retorno

Crie uma versão com teto de 4% e bônus fictício de R$ 1,10. Com a referência de 5%, a oferta de R$ 10,50 com retirada antecipada pode ocupar a segunda posição. Com teto de 4%, a segunda opção fica em R$ 10,30 com retirada no horário normal. Use as sessões de analista, aprovador e operador para registrar o ensaio, conferir a diferença e ativar o pacote. Confira R$ 1,10 de benefício no simulador. Restaure a referência e reproduza a decisão pelo histórico. Se houver um pedido anterior na homologação, confira os termos gravados antes e depois do ensaio.

Para tirar o painel de operação, desative a opção em `Contas/config.php`. Para retornar ao pacote de arquivos anterior, restaure os arquivos e preserve a migração e os registros de decisões. Os efeitos comerciais, a reserva de verba real, as seis áreas completas da gestão e a moderação do atendimento pertencem às próximas entregas da E09.
