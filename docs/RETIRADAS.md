# E07.3 · Preparo, retirada e compras cumpridas

A banca abre **Pedidos da banca**, inicia o preparo e marca o pedido como pronto. Na retirada, registra separadamente a saída física e o recebimento do pagamento. O comprador abre **Meus pedidos** e confirma que recebeu a mercadoria. O histórico mostra o momento e o lado de cada ação. O pagamento é uma declaração da banca.

A confirmação do pagamento pode ocorrer antes ou depois da saída e do recebimento. A compra só chega a **Compra concluída** quando existe saída física, declaração de pagamento e confirmação do comprador no mesmo pedido. Enquanto faltar uma dessas evidências, o histórico mostra a pendência.

## Cancelamento e estoque

Comprador e banca podem cancelar antes da saída, enquanto o pagamento estiver pendente. O cancelamento libera o compromisso em uma única transação. Para pedidos após saída ou com pagamento declarado, abra um protocolo e siga o [fluxo de atendimento e conciliação](SUPORTE.md).

Marcar como pronto mantém o estoque físico. Registrar a saída baixa a quantidade física e encerra a alocação juntos. Um movimento **saida_pedido** referencia a transição D10. Reenvios de saída ou cancelamento retornam o estado vigente, preservando a gravação original. Uma falha no movimento, histórico ou evento pendente desfaz a transação. Retorno de mercadoria, avaliação física e estorno seguem o fluxo de exceções.

## Auditoria e indicadores

Um auditor com sessão elevada pode reproduzir D09 e cada transição D10 pelo identificador do pedido. Os eventos registram fase, autor, momento e vínculo à movimentação quando houver. Os eventos pendentes permanecem no banco para processamento posterior.

Em **Apurar compras por período**, selecione até 31 dias, no horário de Brasília. A consulta usa a data do aceite para delimitar os pedidos e os horários do histórico até o momento do relatório. Ela conta separadamente pedidos cumpridos, pendentes, cancelados, estornos integrais e movimentos por venda externa. O número de compradores atendidos é deduplicado por conta, mesmo com várias compras. Nas origens dos pedidos, uma compra direta, uma comparação validada e uma origem indeterminada aparecem separadamente.

A taxa de participação exige a população elegível fixada antes da exposição, inclusive quem nunca abriu uma oferta. Sem essa base, a tela informa **Sem dados de elegibilidade** e conserva a contagem observada de compradores atendidos. O ensaio T18 usa dez elegíveis e verifica dois compradores distintos atendidos, ou 20%. O ensaio do indicador também verifica a exclusão de um estorno integral.

## Retomada da feira

Ao voltar da loja ou do pedido na mesma aba, a feira usa o endereço anterior para recuperar a busca e os filtros. Mantém a posição da seção e o par enquanto ele for vigente. Se a revisão, o preço ou a composição da dupla mudarem, o servidor carrega os dados atuais e a tela mostra um aviso. O navegador guarda apenas os dados públicos necessários para esse retorno. A sessão de descoberta continua com a validade definida na E06.

## API

As ações usam HTTPS, POST em **acesso.php**, sessão autenticada, origem do domínio e token CSRF.

| Ação | Dados | Resultado |
| --- | --- | --- |
| pedidoTransicao | id da intenção, operação, versão atual, chave de reenvio de 32 dígitos hexadecimais e banca para o espaço vendedor | Fase, pagamento, recebimento, histórico e ações autorizadas |
| pedidoConsultar | id da intenção e banca quando aplicável | Estado vigente do pedido com a trilha das partes |
| pedidoAuditar | id do pedido | Decisões reproduzidas e trilha D10 |
| pedidoIndicadores | inicio e fim em AAAA-MM-DD | D11, corte e contagens autorizadas |

As operações de transição são **preparar**, **pronto**, **pagamento**, **saida**, **receber** e **cancelar**. Uma versão antiga de uma ação ainda pendente recebe 409 e exige consulta. Um reenvio válido recupera o estado atual do mesmo pedido.

## Instalação consolidada

Para instalar a versão atual em www, siga o [guia consolidado do domínio](WWW.md).

- Para uma base nova, aplique 001 a 010 em ordem. Com 001 a 009 conferidas, importe apenas **010_retiradas.sql** no phpMyAdmin. A migração cria o andamento inicial dos pedidos existentes e mantém estoque, compromissos e termos anteriores.
- Na conexão de contas, conceda SELECT, INSERT e UPDATE das colunas **fase**, **pagamento** e **versao** em **agb_andamento_pedido**. Conceda SELECT e INSERT em **agb_transicao_pedido** e acrescente UPDATE da coluna **estado** em **agb_compromisso**. Os privilégios de estoque, eventos e movimentos vêm das etapas anteriores. A feira pública usa os mesmos privilégios da E07.2.
- Instale o par público e privado de **agrobanc-www** do mesmo commit. Preserve **config.php** e **ligacao.php** locais. A raiz acrescenta **retorno.js**. Permissões de conta e arquivos privados seguem o guia do domínio.
- Em retorno à E07.2, mantenha o acesso restrito até reconciliar os estados e compromissos. A versão anterior desconhece as transições de retirada. Preserve os registros da 010 e mantenha a versão que os interpreta enquanto houver operações em conciliação.

## Ensaio de revisão

Em base descartável, habilite a compra direta em uma oferta e publique. Percorra comparação, loja, cotação, aceite, preparo, saída e confirmação. Confira os termos e a decisão na auditoria. Repita saída e cancelamento, simule falha no evento e confira movimentos, estoque físico, compromisso e o relatório D11. Troque o preço durante uma visita à loja e observe o aviso ao retornar à feira.

O comando **php ferramentas/revisar.php --sem-caderno --navegador** executa a suíte por HTTPS local. A conferência da conta SuperDomínios e dos aparelhos é feita na instalação.
