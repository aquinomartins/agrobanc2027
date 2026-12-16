# E04 · Bancas, estoque e ofertas

A instalação do domínio principal está em [WWW.md](WWW.md). Para uma base nova na versão atual, aplique 001 a 011 em ordem. A parte de catálogo usa `005_catalogo.sql`. A migração cria as tabelas de catálogo, perfil, imagens, estoque, revisões e controle de reenvio. Preserve IDs e registros anteriores. Ofertas da E02 e da E03 ficam fora da feira até haver perfil aprovado e uma publicação com os termos da E04. A migração preserva os dados para conferência.

## Preparar a hospedagem

Use PHP 8.3+ de 64 bits com GD e suporte a JPEG, PNG e WebP. Confirme no plano memória de pelo menos 128 MiB, limite de requisição de pelo menos 6 MB, disponibilidade de CPU para redimensionamento e `max_allowed_packet` suficiente para receber um derivado de até 1 MB. O formulário envia JPEG, PNG ou WebP de até 4 MB, num corpo JSON limitado. Tanto o catálogo público como o gerenciamento usam HTTPS.

O pacote **raiz-www.zip** inclui os arquivos públicos de conta e feira e acrescenta `bancas.js`, `bancas.css`, `loja.php` e `foto.php` da E04, além de `feira.php` da E05. O pacote **agrobanc_privado.zip** leva os módulos Catálogo, Feira e Núcleo para o diretório privado. Preserve `ligacao.php`, `Contas/config.php` e `Feira/config.php`. Mantenha SQL, pacotes e backups fora das raízes web.

### Permissões adicionais

A conta da feira permanece somente leitura. Acrescente SELECT em `agb_regiao`, `agb_banca_perfil`, `agb_oferta_termos`, `agb_estoque` e `agb_imagem`. A consulta de fotos usa as mesmas condições de elegibilidade da feira. A conta pública não tem acesso aos registros de conta ou à auditoria.

A conta de identidade mantém as permissões da E03 e recebe as abaixo para permitir a E04. As duas contas se conectam ao mesmo banco. Confirme os privilégios por tabela e coluna com o provedor quando o painel não oferecer esse ajuste.

| Tabela | Concessões para a conta de identidade e catálogo |
|---|---|
| agb_regiao | SELECT, INSERT e UPDATE de ativa |
| agb_categoria, agb_produto, agb_produto_referencia | SELECT e INSERT |
| agb_banca | Acrescentar INSERT. Preservar SELECT e UPDATE de nome |
| agb_membro | Acrescentar INSERT. Preservar SELECT |
| agb_banca_perfil | SELECT, INSERT e UPDATE de retirada, avatar e estado |
| agb_imagem | SELECT, INSERT e DELETE. Chaves estrangeiras preservam fotos usadas |
| agb_lote, agb_movimento, agb_oferta | SELECT e INSERT |
| agb_estoque | SELECT, INSERT e UPDATE de saldo |
| agb_publicacao | SELECT, INSERT e UPDATE de revisao, liberada, retirada_utc, minimo e recado |
| agb_oferta_revisao, agb_oferta_termos, agb_acao_catalogo | SELECT e INSERT |

## Habilitar uma banca

1. Use o procedimento de [CONTAS.md](CONTAS.md) para conceder a função temporária **moderação** a uma conta com chave de acesso aprovada. Depois de confirmar por senha e chave em Minha conta, abra **Administração · moderação**. Cadastre uma região e as categorias. Para cada categoria, escolha g, ml ou unidades e indique se a declaração de açúcar é obrigatória. O núcleo deriva as referências kg, L e dúzia. Cadastre os produtos de referência.
2. Na conta de vendedor, envie **Solicitar Minha banca** com nome, região e ponto público de retirada. O perfil fica pendente. Um titular com vínculo anterior pode cadastrar os dados do perfil da própria banca. Em **Minha banca**, cadastre o avatar e as fotos.
3. Em **Bancas e aprovações**, confira região e dados do perfil. Habilite a banca quando estiverem corretos. Alterar nome, ponto público ou avatar de uma banca habilitada volta o perfil para aprovação e pausa suas ofertas. Suspender uma banca também pausa suas publicações e conserva os registros. Após habilitação, a banca publica novamente as ofertas escolhidas. Desativar uma região oculta as bancas da região enquanto a desativação vigorar. Os próximos passos de suporte e pedidos usarão a mesma identidade.

## Criar e publicar

1. Em **Criar oferta**, escolha um produto de referência para o lote novo ou selecione um lote existente. Para um lote novo, indique conteúdo e saldo inicial em pacotes. Preencha variedade, embalagem, declaração de açúcar quando exigida, preço por pacote, venda mínima e ponto de retirada.
2. Informe os horários de Brasília. O prazo para pedir deve estar no futuro e terminar até o início da janela de retirada. A opção de entrega a combinar mantém retirada disponível e mostra a entrega como pendente de cotação.
3. Envie a capa e, se tiver, uma segunda foto. Confira a prévia e o recado. Salve o rascunho e confirme em **Publicar oferta**. Só a revisão liberada entra na feira e na loja. Banca ou região suspensa, falta de capa, prazo encerrado e saldo abaixo da venda mínima impedem a exibição.
4. Alterar termos cria outra revisão e volta ao rascunho. Confira e publique a revisão nova. As anteriores ficam no banco. Use **Pausar oferta** para retirar imediatamente a revisão da consulta pública.
5. Registre entradas, perdas e vendas externas pela seção **Estoque**. Quantidade, autor, tipo e motivo ficam no histórico. Ofertas do mesmo lote leem o mesmo saldo e não podem vendê-lo em duplicidade por uma movimentação reenviada. A reserva e a confirmação de pedidos pertencem à E07. Para conferir falta física em lote comprometido, use o [procedimento da E08](SUPORTE.md).

A D01 revalida o vínculo ou a função administrativa em cada operação. A D02 avalia a transição antes da gravação. O InnoDB mantém bloqueios sobre revisão e saldo no momento da mudança. O mesmo identificador de envio com conteúdo idêntico devolve o resultado anterior. Se o conteúdo mudar, a API retorna conflito. A publicação nunca deriva preço ou quantidade de um recado.

## Fotos e demonstração

A câmera usa o campo nativo do celular. Se a câmera for cancelada, negada ou indisponível, escolha um arquivo pela galeria. O servidor confere formato e dimensões antes de decodificar. Ele redimensiona para até 1.280 px e grava somente o WebP reprocessado, sem dados do arquivo original, como BLOB no MySQL. PHP entrega os bytes com tipo WebP e sem cache para que pausas e suspensões sejam verificadas novamente. Uma foto associada a revisão ou avatar fica protegida por chave estrangeira.

O artefato **dados-ficticios-e04** é separado da instalação. Importe `02_catalogo_ficticio.sql` apenas em base descartável e vazia após as migrações 001 a 011. A carga cria três produtos, três ofertas por produto e contas fictícias inativas. As fotos ilustrativas são recortes das referências fornecidas ao projeto. Os identificadores e valores são fixos. As datas se ajustam à próxima janela de demonstração. A carga confere se a base está vazia e a repetição não duplica registros.

## Conferência e retirada

- Em duas contas de teste, confira autorização por banca, criação de lote e rascunho, publicação, revisão, pausa, estoque compartilhado, prazo vencido e suspensão de região.
- Teste câmera física e galeria no celular, cancelamento, retorno e reenvio. Confirme no PC a página da loja e as duas fotos. O laboratório usa arquivos de teste nos dois campos do Chromium. Permissões e captura em hardware são verificações no aparelho.
- Antes de receber dados, ofertas e alimentos reais, valide com os responsáveis identificação do fornecedor, ingredientes, condições de retirada, custos, canais de atendimento, correções e obrigações aplicáveis. O aplicativo apresenta os campos de operação. A decisão sobre condições do piloto é externa.
- Para reverter, restrinja o domínio e restaure os arquivos compatíveis preservando os arquivos de configuração. Preserve as tabelas, fotos, movimentos e revisões. Antes de voltar à leitura antiga da feira, mantenha o acesso fechado e confira quais registros ela considera visíveis.
