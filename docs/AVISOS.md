# E08.2 · Avisos, agenda e resultados

Em **Minha conta → Avisos e alertas**, o comprador acompanha avisos de pedidos e protocolos, escolhe a região que abre na feira pelo atalho e cria alertas por produto e região. O alerta de preço usa o preço anunciado por pacote. O de disponibilidade procura uma oferta vigente com saldo para o mínimo. A conta pode manter até oito alertas abertos, incluídos os pausados. Pode reutilizar as preferências já criadas. O total histórico é limitado a 24 combinações por conta.

A preferência pode ser pausada, retomada ou encerrada. Uma revisão anunciada gera no máximo um aviso por preferência. A rotina procura a oferta de menor preço que corresponde à escolha. Cada aviso de oferta expira no primeiro prazo entre o vencimento do anúncio, o início da retirada e 24 horas. O link abre a loja, que reavalia a disponibilidade. Avisos ficam no aplicativo.

Nos pedidos, **Baixar comprovante do pedido** gera um arquivo de texto com a referência, os termos, os valores, a retirada e o estado observado. A declaração de pagamento continua identificada como declaração da banca.

## Agenda e resultados

- **Minha banca → Agenda, avisos e resultados** mostra retiradas em preparação por janela, conversas cuja última mensagem foi do comprador e avisos da própria banca. Membros ativos têm acesso pelo espaço vendedor selecionado. A marcação de leitura da caixa é compartilhada pela banca. Cancelamentos saem da agenda e continuam em **Pedidos da banca**.
- A banca consulta impressões registradas por posição, aberturas, compras e perdas por produto em até 31 dias. Os resultados usam dados da própria banca e excluem estornos integrais das compras cumpridas. Compradores consultam apenas o resumo de seus pedidos. A data de confirmação delimita os pedidos do período. As transições são avaliadas até o instante do relatório. Impressões, aberturas e perdas entram pelo instante do evento. O fuso exibido é o de Brasília.
- Em **Administração → Operação dos avisos**, o operador de suporte com chave de acesso pode consultar eventos pendentes, atraso superior a 30 minutos, falhas em reenvio, lotes em conferência e pedidos cuja janela terminou. A tela registra o horário e a duração do último lote. O botão processa um lote. Se já houver execução em andamento, a segunda retorna ocupada.

## Processamento no cPanel

A fila de pedidos foi introduzida na 009. Ao processar um evento, o executor cria o aviso de cada parte e só então marca o evento como processado. Cada destino recebe uma única gravação, mesmo após tentativa duplicada. Uma falha durante o evento desfaz as gravações desse evento e o adia em 15 a 60 minutos. Eventos anteriores à janela de sete dias são encerrados sem gerar avisos novos.

Cada execução trata até 24 eventos e 12 preferências. Uma preferência pode voltar à fila após 15 minutos. O bloqueio no banco impede que duas invocações processem o lote ao mesmo tempo. A fila pode atrasar se a demanda superar esses limites. A validade de anúncio, os compromissos de estoque e as compras são avaliados na requisição.

Para agendar, no cPanel abra **Tarefas Cron** e use um intervalo de 15 minutos ou mais. Informe o executável de PHP 8.3+ aprovado pelo provedor e o caminho privado **agrobanc_privado/Avisos/executar.php**. O script usa a conta de banco de **Contas/config.php**. O resumo de execução contém apenas contagens. A alternativa é **Processar um lote** na administração de suporte. Essa opção exige sessão elevada. Com qualquer uma delas, confira o horário do último lote. Se a fila se acumular, confira cron e permissões. Se houver pedidos parados ou lotes divergentes, abra a agenda ou o protocolo correspondente antes de reenviar avisos.

## Instalação e revisão

1. Faça o backup da base e preserve as configurações locais. Depois de 001 a 011, importe **012_avisos.sql**. Confira o ID e a soma em **agb_migracao**.
2. Conceda à conta de **Contas/config.php** os privilégios adicionais abaixo. Preserve os privilégios anteriores e as duas conexões.
3. Instale os dois ZIPs da mesma execução de **agrobanc-www**. Confira **avisos.php** e **avisos.js** na raiz do www e **Avisos/** na pasta privada. O PHP do cron fica fora da web. Preserve **config.php** e **ligacao.php** locais.
4. Em instalação restrita, abra **Avisos e alertas** e escolha região e produto. Confirme um pedido, baixe o comprovante, entre no espaço da banca e confira a agenda. Processe o lote, abra as duas caixas e repita o processamento. Confira as permissões com outra banca e faça o teste com o cron parado e ativo.
5. Confira o relatório da própria banca com uma abertura, um pedido, um estorno e uma perda registrada. Verifique o estado vazio em uma conta sem compras.

| Tabela | Privilégios adicionais de contas |
| --- | --- |
| agb_evento_pedido | UPDATE de processado, adiamento e tentativas |
| agb_alerta | SELECT, INSERT e UPDATE de estado, teto e verificada |
| agb_preferencia_regiao | SELECT, INSERT e UPDATE de regiao |
| agb_aviso | SELECT, INSERT e UPDATE de lido |
| agb_rotina_aviso | SELECT e UPDATE de ultima, duracao_ms, tratados, falhas e alertas |

Em caso de retorno à E08.1, interrompa o cron e restaure a dupla anterior de arquivos com o acesso restrito. Preserve a migração 012 e a fila. A versão anterior continua gravando eventos, que podem ser processados quando a E08.2 voltar.
