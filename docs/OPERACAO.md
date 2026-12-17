# E08.3 · Resultados e operação da feira

Abra **Minha conta → Administração · auditoria → Resultados da operação** após elevar a sessão com a chave de acesso. Escolha até 31 dias no fuso de Brasília. Custos e indicadores gerais ficam disponíveis somente para auditoria elevada. As bancas continuam com o relatório da própria operação.

## Indicadores e limites da leitura

- **Participação** divide as bancas com pelo menos uma compra cumprida no período pelas bancas atualmente elegíveis. Uma banca elegível tem perfil habilitado em região ativa e pelo menos uma oferta pública vigente com saldo para o mínimo. O numerador usa essa mesma população. É um retrato no momento da consulta. A elegibilidade histórica do início do período não está disponível.
- **Pedidos** entram pelo dia da confirmação. O núcleo D11 avalia as evidências até o momento do relatório. A compra cumprida requer saída, pagamento declarado e recebimento. Estornos integrais e cancelamentos são separados. Exibições por posição e perdas entram pela data do evento. Região e categoria são as do cadastro atual da banca e do produto, porque o histórico anterior não congelava esses dois campos.
- **Abastecimento** registra pesquisas na primeira página com uma região selecionada, nome exato de um produto e sem filtros que restrinjam preço, prazo, quantidade ou composição. Se houver produtos homônimos em unidades diferentes, selecione a unidade para a pesquisa contar. Cada solicitação conta uma vez, mesmo que seja uma atualização da página. A tabela grava somente o total diário por produto e região. O texto digitado, a conta e o identificador da sessão ficam fora da tabela.
- **Sem estoque** é o subconjunto das buscas com zero opções para as quais havia anúncio vigente e o saldo era insuficiente. Os demais zeros incluem ausência de anúncio vigente, região sem oferta e lote bloqueado por conferência. A unidade é obrigatória no catálogo local. Um cadastro externo sem unidade deve ser corrigido na origem antes da importação. A coleta começa após a instalação da migração 014.
- **Custos** são informados manualmente para o período consultado. Some hospedagem, arquivos, avisos e suporte nas respectivas categorias. Informe zero em categorias sem despesa e use o teto aprovado pelo titular. O painel sinaliza quando o total ultrapassa esse teto. O custo unitário divide o total pelo número de compras cumpridas quando houver pelo menos uma. Os valores do formulário servem para a consulta. Guarde os comprovantes e o fechamento no controle interno do piloto.

## Contingência

Use o canal de atendimento confirmado pelo titular antes de iniciar o piloto. Enquanto a loja responder, o canal interno é **Meus protocolos**. Em caso de queda, use o canal alternativo divulgado pelo titular. O provedor recebe horário, status, domínio e referência de log, quando houver. A pessoa responsável pelo suporte registra o incidente, identifica os pedidos afetados e informa a próxima atualização.

| Ocorrência | Primeira ação | Conferência para encerrar |
| --- | --- | --- |
| Loja indisponível, erros ou lentidão | Confira HTTPS, o registro de erros do cPanel e os tempos de resposta de feira e conta. Acione o provedor se persistir. | Confirme acesso, busca e pedido de ensaio em ambiente restrito. |
| Pedido duplicado relatado | Compare as referências em **Meus pedidos**. Abra protocolo e confronte intenção, aceite, compromisso e movimento de estoque. | Atribua cada registro ao pedido correto e aplique cancelamento ou estorno pelo fluxo do sistema. |
| Retirada perdida ou contestada | Confira janela, evidências e histórico. Abra protocolo com comprador e banca. | Registre a resolução e a eventual conciliação. Mercadoria devolvida passa por avaliação antes de retornar ao saldo. |
| Abuso ou acesso indevido | Registre a referência no canal de suporte e encaminhe à função responsável pelo caso. Preserve o histórico para auditoria. | Confirme as permissões e restrições aplicadas com a função responsável. |
| Fila de avisos atrasada ou cron parado | Em **Operação dos avisos**, confira eventos com mais de 30 minutos. Execute um lote com a conta autorizada após verificar a rotina. | Confirme o horário, os reenvios e as caixas das duas partes. As compras e o vencimento de ofertas continuam sob validação nas requisições. |
| Lote divergente ou janela encerrada | Confira os casos ativos e os pedidos parados em **Operação dos avisos**. Faça a conferência física antes de liberar novas vendas. | Confirme saldo, compromissos e o destino dos pedidos já aceitos. |

## Plano do teste da análise gráfica

Compare cartões com e sem a análise gráfica, com a mesma regra de ordenação, ofertas e critérios de elegibilidade. A medida principal é a proporção de compradores elegíveis que concluem pelo menos uma compra no período. Fixe a população antes da primeira exposição. Registre cancelamentos, compras cumpridas, tempo de decisão e perda de estoque para interpretar o resultado. Use uma janela de 28 dias e aguarde mais sete dias para consolidar as evidências e os estornos antes da leitura.

Como premissa de planejamento, uma taxa de 10% e um efeito mínimo de cinco pontos percentuais exigem cerca de 685 compradores por grupo com 80% de poder e nível bilateral de 5%, sob independência. Estoque compartilhado pode deslocar compras entre grupos. Nesse caso, agrupe sessões que veem o mesmo estoque e planeje a alocação por feira ou janela com lotes independentes. Para grupos de 20 compradores e correlação intragrupo de 0,05, a premissa sobe para cerca de 1.336 compradores por braço. Recalcule usando o piloto. Se a população, a duração ou a independência do estoque forem insuficientes, use os dados para descrição e planejamento. O teste ainda depende de aprovação e execução no piloto.

## Instalação e retorno

1. Faça backup e aplique **014_resultados_operacao.sql** após a migração 013 pelo phpMyAdmin. Confira o ID 014 e a soma no manifesto da entrega.
2. Conceda `SELECT, INSERT, UPDATE (zero,uma,varias,sem_estoque)` em `agb_busca_abastecimento` à conexão de **Feira**. Conceda apenas `SELECT` nessa tabela à conexão de **Contas**. Preserve os privilégios anteriores.
3. A partir do artefato `agrobanc-www`, na raiz atualize `conta.js`, `avisos.js` e `atendimento.css`. Na pasta privada atualize `Feira/Catalogo.php`, `Feira/Comparacoes.php`, `Nucleo/Acesso.php`, `Pedidos/Indicadores.php` e `Avisos/Modulo.php` e adicione `Avisos/ResultadosOperacao.php`. Preserve `ligacao.php` e os arquivos de configuração locais.
4. Em ambiente restrito, pesquise pelo nome exato de um produto com região selecionada. Confira a consulta em **Resultados da operação** com a sessão de auditoria elevada. Verifique uma oferta disponível e outra situação sem estoque. Confira o total de compras cumpridas com os pedidos e simule um gasto acima do teto. Confira também o acesso de uma conta comum.
5. Para retornar, restaure o par de arquivos anterior e preserve a tabela de contagens e o registro da migração. A coleta e o painel voltam quando os arquivos da E08.3 forem reinstalados.
