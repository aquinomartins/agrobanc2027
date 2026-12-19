# E07.1 · Conversa privada e cotação

Na loja, abra **Conversar com** no anúncio que deseja consultar. Depois de entrar na conta, o comprador volta ao canal da oferta. Uma mensagem só é registrada ao tocar em **Enviar mensagem**. Para retomar, abra **Minhas conversas** na conta.

No espaço vendedor, abra **Conversas da banca**. Titulares e atendentes com vínculo ativo podem acompanhar os canais da banca selecionada depois da primeira mensagem do comprador. Nome, papel e data acompanham cada fala. O histórico é paginado e as mensagens recentes são consultadas enquanto a aba está visível, com intervalo progressivo e atualização manual.

As mensagens do seu lado aparecem à direita. As recebidas aparecem à esquerda. O histórico abre nas mensagens mais recentes e mantém a posição quando você pede as anteriores. O campo de envio fica abaixo da conversa. **Ver conversas** volta à caixa de entrada e **Voltar ao anúncio** leva à oferta.

## Cotar a oferta

**Calcular cotação** abre a revisão pelo anúncio, inclusive para visitantes. O preço vem da revisão publicada. A quantidade é informada em pacotes inteiros e respeita o mínimo e o saldo atual. A tela mostra banca, produto, lote, conteúdo, modalidade, janela, subtotal, encargos e total. A cotação de retirada tem encargos de R$ 0,00. Quando a banca oferece entrega a combinar, o subtotal das mercadorias permanece visível e o frete e o total ficam a combinar.

Uma revisão antiga pede retorno ao anúncio atualizado. A cotação tem validade de até cinco minutos, limitada pela vigência do preço. Saldo e termos são observados na consulta e são verificados novamente no [aceite da E07.2](PEDIDOS.md). Conversa e cotação mantêm o saldo livre.

## Contrato JSON

As operações usam o POST de mesma origem em **acesso.php**, com **Content-Type application/json** e **X-CSRF-Token**. O GET **acesso.php?atendimento=1** devolve o token e a situação da sessão. Os IDs de oferta, banca, conversa e chave de mensagem têm 32 dígitos hexadecimais. As respostas privadas usam **Cache-Control no-store**.

| Ação | Dados | Resposta |
| --- | --- | --- |
| conversaAbrir | oferta | ID do canal do comprador com a oferta |
| conversas | banca para a caixa da banca, antes opcional | Até 30 canais, cursor para a próxima página |
| mensagens | id, banca para a caixa da banca, antes ou depois opcional | Canal, até 30 mensagens em ordem crescente, indicação de mais resultados |
| mensagemEnviar | id, texto, chave e banca para fala da banca | Número, lado, nome, texto e hora UTC da mensagem gravada |
| cotacaoCalcular | oferta, revisao, pacotes opcional, modalidade | Termos vigentes, decisão D04, valores em centavos e validade em segundos UTC |

A consulta inicial de mensagens retorna as 30 mais recentes. Para atualizar, informe em **depois** o último número recebido. Para buscar história anterior, informe em **antes** o primeiro número exibido. O limite de texto é 2.000 caracteres. Exemplo de envio em um canal existente:

~~~json
{
  "acao": "mensagemEnviar",
  "id": "aaaabbbbccccddddeeeeffff00001111",
  "chave": "d0e1f2030405060708090a0b0c0d0e0f",
  "texto": "Posso retirar no horário do anúncio?"
}
~~~

O servidor serializa a numeração das mensagens na linha da conversa. O reenvio com a mesma chave e texto no mesmo canal retorna a mensagem gravada. Uma chave usada com texto ou lado diferentes recebe 409. A mensagem e seu número avançam na mesma transação. Uma conta fora da conversa recebe 404. Um vínculo de banca ausente, revogado ou fora do espaço selecionado recebe 403. As operações administrativas preservam o isolamento do conteúdo. Ocorrências de segurança guardam recurso, ação e resultado sem copiar mensagens.

A tabela **agb_conversa** relaciona comprador e oferta de forma única e obtém a banca pelo catálogo. **agb_mensagem** referencia a conversa e o autor, identifica o lado, guarda o nome exibido no envio, a hora, a chave idempotente e o identificador da decisão D07. A conta da feira pública permanece sem privilégios nessas tabelas. Use o processo de privacidade existente para solicitações sobre dados pessoais. A retenção operacional das conversas reais precisa ser definida com o titular antes do piloto.

## Instalar e conferir

1. Em base nova, importe 001 a 008 em ordem. Se 001 a 007 já estiverem conferidas, aplique apenas **008_atendimento.sql** no phpMyAdmin. Verifique o registro 008 e o manifesto.
2. Conceda à conexão de contas **SELECT, INSERT e UPDATE(ultima)** em **agb_conversa** e **SELECT, INSERT** em **agb_mensagem**. Preserve as configurações locais e os privilégios existentes da E06.
3. Use os dois ZIPs do artefato **agrobanc-www** do mesmo commit. A raiz pública ganha **atendimento.php**, **atendimento.js** e **atendimento.css**. O módulo **Atendimento** fica no diretório privado.
4. Em uma base de ensaio, publique uma oferta, abra a loja como comprador, calcule a cotação, escreva uma mensagem e responda como atendente. Verifique a recusa em uma conta de outra banca. Para testar entrega a combinar, habilite essa modalidade na oferta e simule também a retirada.
5. Para retornar à E06, recupere os dois pacotes E06 e retire da raiz os três arquivos novos de atendimento. Mantenha as tabelas da 008, as conversas gravadas e as configurações privadas.

A suíte de laboratório pode ser executada com **php ferramentas/revisar.php --sem-caderno --navegador**. Ela usa HTTPS local e dados descartáveis. A confirmação de pedidos está em [PEDIDOS.md](PEDIDOS.md).

## Atualizar a tela de conversas

No cPanel, faça uma cópia dos arquivos a substituir. Envie os scripts e a folha de estilos do ZIP de atualização à raiz pública e substitua `atendimento.php` por último. Preserve `acesso.php`, `ligacao.php` e a configuração da instalação. Esta atualização da tela dispensa uma nova migração.

Abra **Conversar com** em um anúncio da homologação. Teste o retorno após entrar, envie uma mensagem e responda por **Conversas da banca**. Se a tela exibir um erro, anote a mensagem e a referência pública, quando houver. Para reverter, restaure os arquivos da cópia.
