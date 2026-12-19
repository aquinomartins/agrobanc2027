# E07.2 · Revisão, aceite e estoque comprometido

O comprador pode cotar na loja, revisar os termos e confirmar o pedido para retirada. Para mostrar **Revisar pedido**, a banca precisa habilitar **Compra direta para retirada** e publicar a revisão correspondente. Ofertas publicadas antes da migração continuam disponíveis para consulta, cotação e conversa. Uma nova revisão habilitada pela banca libera a confirmação pelo anúncio.

## Caminho do comprador e da banca

1. Na loja, abra **Calcular cotação**. Confira os pacotes, os valores e a janela. Uma entrega com frete a combinar pode ser cotada. O fluxo de confirmação desta entrega usa retirada.
2. Abra **Revisar pedido** e entre na conta, quando necessário. A tela informa os termos da intenção e seu prazo. **Voltar à loja e ajustar** permite preparar nova revisão.
3. Toque em **Confirmar pedido para retirada**. Quando a resposta se perder, a página consulta a mesma intenção antes de permitir nova tentativa. Reabrir o endereço do pedido recupera seu estado. Se houver alteração, a tela exibe a cotação atual quando a oferta ainda comporta a mesma quantidade. A confirmação exige uma nova revisão.
4. Consulte o resultado em **Meus pedidos**. O titular e o atendente habilitado veem os pedidos da própria banca em **Pedidos da banca**. No painel de auditoria elevado, informe o ID do pedido em **Reproduzir decisão do pedido**.

## Contrato e integridade

As ações usam POST JSON em **acesso.php**, com HTTPS, sessão autenticada, origem do domínio e token CSRF.

| Ação | Campos | Resultado |
| --- | --- | --- |
| pedidoRevisar | oferta, revisao, pacotes, modalidade, chave de 32 dígitos hexadecimais e par opcional | Intenção por comprador, termos, resumo SHA-256 e prazo de até cinco minutos |
| pedidoConfirmar | id da intenção e resumo recebido na revisão | Mesmo pedido em caso de reenvio íntegro. Divergência, falta de saldo ou revisão vencida retorna 409 |
| pedidoConsultar | id da intenção, banca apenas na caixa da banca | Termos e resultado autorizados para o comprador ou a banca |
| pedidosListar | banca e antes opcionais | Até 30 pedidos confirmados e cursor da página seguinte |
| pedidoAuditar | id do pedido | Reprodução D09 e D08, origem direta, por comparação validada ou indeterminada |

O aceite relê perfil da banca, publicação, saldo e termos sob bloqueios InnoDB. A D04 calcula o valor e a D09 vincula revisão, ator, intenção, prazo e estoque. A D08 registra benefício zero nesta política sem campanha. O aceite grava pedido, compromisso, atualização do estoque comprometido e evento **pedido_confirmado** na mesma transação. O evento nasce pendente. A operação mantém a elegibilidade e o compromisso locais ao banco durante todo o aceite. Uma falha no evento reverte o conjunto.

A intenção guarda os termos revistos em bytes preservados. O pedido referencia essa intenção de forma única e guarda a memória reproduzível da decisão, com o mesmo resumo. O saldo da feira, da cotação e da publicação é o saldo físico menos o comprometido. O ajuste de estoque rejeita movimento que deixaria o físico abaixo dos compromissos. A baixa física, a liberação do compromisso, o registro do pagamento e a conclusão da retirada são descritos em [RETIRADAS.md](RETIRADAS.md).

## Instalação e retorno

- A E07.2 usa as migrações 001 a 009. Para a versão atual, siga [WWW.md](WWW.md). Se 001 a 008 já estiverem conferidas, importe apenas **009_pedidos.sql** no phpMyAdmin. A coluna **comprometido** começa em zero e o saldo físico existente é preservado.
- Conceda SELECT em **agb_venda_direta** à conta da feira. Na conexão de contas, conceda SELECT e INSERT em **agb_venda_direta**, **agb_intencao**, **agb_pedido**, **agb_compromisso** e **agb_evento_pedido**. Acrescente UPDATE da coluna **comprometido** em **agb_estoque** aos privilégios existentes.
- Atualize os ZIPs público e privado do mesmo artefato **agrobanc-www**. Preserve as configurações. A raiz ganha **pedido.php**, **pedido.js** e **termos.js**. O módulo **Pedidos** fica fora da raiz web.
- Em retorno, restrinja a aplicação durante a conferência. A E07.1 interpreta o saldo físico como disponível. Se existirem compromissos ativos, mantenha o serviço em manutenção e preserve a versão que os contabiliza até reconciliá-los. Após a conferência de saldo, restaure os pacotes anteriores em conjunto e preserve as tabelas e o histórico da 009.

Os ensaios automatizados usam compradores distintos disputando ofertas do mesmo lote. Também cobrem reenvio, erro intermediário, consulta da banca e reprodução pelo auditor. Execute **php ferramentas/revisar.php --sem-caderno --navegador** para reproduzir o roteiro com dados descartáveis.

## Atualizar a tela de pedidos

Os cartões de **Meus pedidos** e **Pedidos da banca** mostram produto, situação, quantidade, valor e data. Abra um cartão para conferir o resumo, a retirada, o pagamento e o histórico. Uma falha na consulta oferece uma nova tentativa na mesma tela.

Faça uma cópia dos arquivos a substituir. Envie os scripts e a folha de estilos da pasta `publico` do ZIP para a raiz web e substitua `pedido.php` por último. Preserve `acesso.php`, `ligacao.php` e a configuração da instalação. Esta atualização dispensa uma nova migração. Teste a lista e o mesmo pedido com as contas de comprador e vendedor. Para reverter, restaure os arquivos copiados.
