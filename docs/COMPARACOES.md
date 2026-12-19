# E05 · Busca, filtros e comparação de ofertas

A feira permite escolher a região manualmente, buscar pelo produto e combinar variedade, unidade, quantidade desejada, dia de retirada, preço máximo por pacote e exigência de ausência de açúcar adicionado. A preferência por sábado funciona em Recomendadas. O filtro por dia permanece obrigatório nos dois modos.

## Como o servidor escolhe

1. O catálogo lê a revisão publicada e restringe a região, a situação da banca, a validade, o horário de retirada e a presença de foto.
2. A D03 valida as restrições, a dimensão e o estoque para o tamanho da compra. Sem medida ou variedade declarada, a oferta fica fora do cálculo. “Sem açúcar” exige declaração expressa. As entradas de cada comparação compartilham região, categoria e unidade. Sem categoria, a feira usa o produto e a variedade normalizada. Embalagem e açúcar aparecem como atributos próprios.
3. A D04 mantém o preço unitário como numerador e denominador inteiros. O custo de retirada usa pacotes inteiros e respeita a venda mínima. Em entrega que depende de cotação, mostra “frete a combinar” e devolve total nulo.
4. A D05 seleciona bancas distintas. Uma republicação do mesmo lote só fornece uma candidata. Menor preço ordena pelo preço por unidade de referência. Recomendadas pode escolher como segunda oferta uma retirada mais cedo com adicional de até 5% ou priorizar sábado quando selecionado. A ordem de preços diferentes em Menor preço é estrita. O desempate usa a semente da sessão apenas quando preço, desembolso, horário e declaração de açúcar forem equivalentes.
5. A diferença é calculada sobre o maior preço de referência e arredondada para exibição. Diferenças inferiores a um centavo aparecem como proximidade. Uma oferta vira opção avulsa sem percentual. O estado vazio mantém os filtros e oferece a opção de limpá-los.

A lista usa seis grupos por página, considerando categoria, região e unidade. As restrições da D03 podem esvaziar uma página sem esgotar a próxima. A busca filtra regiões já ativas e usa a collation do produto para encontrar “açaí” ao digitar “acai”. Uma busca por variedade exige o texto declarado, normalizado em minúsculas e com espaços internos agrupados.

## API na mesma origem

**GET `feira.php`** retorna `dados.pares`, `dados.pendentes`, `dados.conjuntos` e `dados.mais`. O primeiro GET emite o cookie da sessão de comparação. Aceita as mesmas chaves da feira.

Teste | Consulta de exemplo | Resultado esperado
---|---|---
Duas bancas | `?q=acai&ordem=preco` | Dois IDs em ordem, revisões, política, cálculos e análise
Uma banca | `?q=acai&semAcucar=1` | Uma opção na carga fictícia e análise nula
Variedade incompatível | `?q=acai&variedade=Williams` | Lista vazia com identificador para auditoria quando há candidatas descartadas
Frete ausente | `?q=acai&modalidade=entrega` | Ofertas de entrega ainda sem cotação em pendentes, com total nulo
Pacotes | `?q=acai&unidade=g&quantidade=1000&ordem=preco` | Preço por kg e desembolso pelos pacotes inteiros
Região | `?regiao=<ID da região>` | Apenas o recorte de região escolhido
Sábado obrigatório ou preferido | `?q=pera&dia=7` ou `?q=pera&preferencia=sabado` | Exigência elimina outros dias. Preferência mantém os demais elegíveis

A API aceita `ordem=preco` ou `ordem=antecipar`, `preferencia=antecipar` ou `preferencia=sabado`, `modalidade=retirada` ou `modalidade=entrega`, `semAcucar=0` ou `semAcucar=1`. O parâmetro `dia` aceita 0 para qualquer dia e 1 a 7 de domingo a sábado. Quantidade requer unidade `g`, `ml` ou `un`. `precoMax` aceita reais por pacote. `pagina` começa em 1. Entrada inválida retorna 400.

**GET `feira.php?id=<identificador>`** recupera a mesma decisão na sessão que a gerou. A memória vincula o ID a política, instante, ofertas e revisões. A seleção pode ser repetida no mesmo bloco de 30 segundos com fatos iguais na mesma sessão. Ela vale até cinco minutos e termina antes se a oferta vencer. O servidor relê disponibilidade, valores e revisão das selecionadas. Mudança material retorna 409 e a interface fecha os detalhes. 404 indica que a comparação não está acessível naquela sessão.

**POST `feira.php`** aceita JSON da mesma origem com `id`, `posicao` de 1 a 2 e `evento` igual a `visivel` ou `abrir`. Retorna 204, inclusive em reenvio idempotente. Uma busca ou pré-carga não grava exposição. A interface envia a vista apenas após pelo menos metade do cartão ficar visível na aba ativa por 650 ms. O evento de abertura acompanha uma conferência válida. São sinais do navegador e servem para análise de uso. Troca, favoritos e acompanhamento de bancas estão descritos em [FEIRA.md](FEIRA.md). Conversa e aceite pertencem à etapa de atendimento.

## Reprodução por ID

No painel de auditoria com sessão elevada, informe o ID exibido na comparação. O servidor refaz o cálculo, mostra a ordem e as razões matemáticas, apresenta os códigos de exclusão e lista as exposições registradas. Nos casos com zero opções em um recorte consultado, o ID de diagnóstico fica na lista `conjuntos` da API. A sessão de comparação usa um identificador aleatório desvinculado da conta. As tabelas analíticas guardam apenas fatos econômicos, IDs opacos e sinais de uso. E-mail, conta, IP e texto de busca não entram na memória da aplicação. Antes de usar dados reais, confirme com os responsáveis retenção e acesso, incluindo os registros de acesso do provedor. O painel respeita a função auditoria da E03. A API pública mostra apenas os motivos necessários para compreender a seleção.

## Instalação e testes

- A E05 usa 001 a 006. Com 001 a 005 já conferidas, aplique somente `006_comparacoes.sql`. A migração cria `agb_comparacao` e `agb_exposicao`. As ofertas e as tabelas anteriores permanecem no banco.
- Conceda SELECT e INSERT em `agb_comparacao` e `agb_exposicao` ao usuário da feira. As tabelas de catálogo seguem com SELECT. Conceda somente SELECT nas duas tabelas novas ao usuário de identidade para auditoria. Use PHP com mbstring e as extensões já requeridas nas etapas anteriores. Preserve os arquivos de configuração.
- `feira.php` é acrescentado ao pacote público. O módulo de comparação e a memória são lidos e gravados por PHP e PDO. O painel e políticas continuam no diretório privado.
- Execute o laboratório usual nos dois servidores MySQL. `testes/comparacoes.php` consulta a API por HTTPS e imprime exemplos reduzidos para duas, uma e zero opções, variedade incompatível e frete a combinar. `testes/decisoes-e05.php` verifica medidas, fronteira de 10%, igualdade e desempate. A suíte do Chromium confere exposição, abertura, tela desatualizada e consulta do auditor.
- Em retorno para E04, restaure os pacotes compatíveis e mantenha a migração 006 e o histórico. Nenhuma restauração sobre ofertas posteriores é necessária para trocar somente os arquivos.
