# E08.1 · Protocolos e conciliação

Em **Meus pedidos** ou **Pedidos da banca**, abra um pedido aceito e escolha **Abrir protocolo**. Os motivos incluem retirada, cancelamento, pagamento e devolução. Cada protocolo tem histórico próprio e prazo inicial de resposta de 48 horas. As observações aparecem para o comprador, para os membros autorizados da banca do pedido e para quem assumiu o atendimento.

Em **Atendimento de suporte**, o operador com papel **suporte** confirma a sessão por chave de acesso e vê a fila. Ao assumir um protocolo, pode ler o histórico, responder e registrar o desfecho. Protocolos de atendentes com acesso revogado ou vencido podem ser assumidos novamente. O vínculo ao pedido não concede ao suporte acesso à conversa privada de negociação.

## Cancelamento, estorno e devolução

- A conciliação de um cancelamento anterior à saída, com pagamento pendente, libera o compromisso. O saldo físico se mantém até ser conferido.
- Para registrar estorno integral, confirme no protocolo que o valor foi devolvido fora do sistema. Antes da saída, o registro de estorno também cancela o pedido e libera o compromisso. Depois da saída, o estoque físico e o movimento de saída permanecem no histórico. O pedido estornado integralmente deixa de contar como compra cumprida no relatório.
- Em um protocolo de devolução, a banca registra a quantidade física devolvida até o total que saiu. Os pacotes ficam registrados em quarentena, fora do saldo vendável. O suporte pode registrar que avaliou a devolução.

O histórico registra as decisões D12 do protocolo e vincula os efeitos sobre o pedido à D10. Operações repetidas com a mesma chave e os mesmos dados recuperam o registro existente. A abertura e a resolução entram na fila de eventos do pedido. O processamento e a consulta dos avisos estão no [guia da E08.2](AVISOS.md).

## Falta física no lote

Em **Estoque**, o titular da banca registra a quantidade encontrada na conferência. Uma contagem abaixo dos compromissos bloqueia as ofertas do lote e novas saídas, e abre protocolos para os pedidos com compromissos ativos. O saldo registrado segue disponível para conciliação e o histórico conserva a quantidade observada na conferência.

Reponha os pacotes ou trate os compromissos pelos protocolos. Depois, registre outra contagem. Se a quantidade for suficiente para os compromissos restantes, a conferência registra a perda apurada e libera o lote. Uma reposição que eleve o saldo físico registrado é lançada antes da conferência como **Entrada**.

## Ações do servidor

As ações abaixo usam POST em **acesso.php** com sessão autenticada, origem do domínio e token CSRF.

| Ação | Campos e escopo |
| --- | --- |
| casoAbrir | Pedido, tipo, texto, chave de reenvio e banca no espaço vendedor |
| casosListar | Banca no espaço vendedor ou gestão no espaço de suporte. Aceita o cursor anterior devolvido pelo servidor |
| casoConsultar | Identificador do protocolo e escopo da sessão |
| casoRegistrar | Identificador, operação e chave de reenvio. Recebe texto, quantidade, desfecho e confirmação de estorno conforme a operação |
| loteConferir | Banca, lote, saldoAtual, contado e chaveEnvio. Restrito ao titular da banca |

## Instalação no domínio principal

1. Siga o [guia do domínio](WWW.md). Após 001 a 010, aplique **011_suporte.sql** pelo phpMyAdmin e confira o registro e a soma em **agb_migracao**.
2. Na conexão de contas, conceda SELECT e INSERT em **agb_caso**, **agb_caso_evento**, **agb_ocorrencia_estoque** e **agb_devolucao_quarentena**. Conceda UPDATE de **responsavel** e **status** em **agb_caso**, e UPDATE de **conferida** em **agb_ocorrencia_estoque**.
3. Na conexão da feira, conceda SELECT em **agb_ocorrencia_estoque** para que o catálogo respeite o bloqueio. Preserve os privilégios já utilizados para pedidos, estoque e eventos.
4. Instale o par público e privado de **agrobanc-www** da mesma execução. O pacote inclui **Suporte/** na área privada e **suporte.php** e **suporte.js** na raiz pública. Preserve as configurações locais.
5. Com o acesso restrito, teste abertura, consulta, atribuição e encerramento de um protocolo com contas de ensaio. Confira a separação entre compradores, bancas e operadores. Use um lote de ensaio para conferir o bloqueio e a liberação do catálogo.

Em uma reversão, preserve o histórico e mantenha o acesso restrito enquanto houver lotes bloqueados ou conciliações pendentes. A versão anterior do catálogo desconhece o bloqueio registrado na 011. Verifique as ofertas e compromissos afetados antes de restabelecer o acesso.
