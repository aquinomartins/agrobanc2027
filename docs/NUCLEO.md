# Núcleo E02

O serviço PHP usa Contexto, Decisao e Tipo. Uma ação recebe ator, recurso, instante, revisão, hash dos fatos, versão da política e finalidade. A identidade da decisão é um hash determinístico desses campos, dos valores, motivo e versão do avaliador. O servidor refaz a conta antes de qualquer registro. O hash identifica conteúdo e não concede permissão.

## Registro inicial

Regra | Código responsável | Fonte, unidade e controle | Exemplo verificável
---|---|---|---
D04 · FC01 e FC02 | Precos::calcular | Revisão e lote. Centavos por pacote, g, ml ou unidades de uma dúzia. Demanda e mínimo positivos. Sem saldo ou com frete pendente o total fica ausente | 600 g a R$ 12 resultam em R$ 20/kg e R$ 24 para atender 1 kg
D04 · FC03 | Precos::selecionar | Diferença sobre a maior referência. Somente produtos e unidades iguais | R$ 23 e R$ 25 dão 8%
D05 · FC04 | Precos::selecionar | Adicional sobre a menor referência em pontos-base. Depende de D04. Empates usam o identificador em ordem binária | 869 e 870 pontos-base separam os dois casos de retirada
D08 · FC06 e FC07 | Resultado::cotar | Simulação de teto, compromissos, gasto líquido, pagador e elegibilidade. Sem reserva de verba | R$ 1 limitado a R$ 0,50 de produtos
D11 · FC08 a FC13 | Resultado::apurar | Coorte e período únicos. Um retrato por pedido consolidado. Comissão em pontos-base arredondada por pedido. Custos em centavos. Hipótese de ticket constante | 100 cumpridos a R$ 50 geram R$ 5.000 em vendas e R$ 500 de receita a 10%
D11 · FC14 a FC16 | Resultado::comparar | Depende de D08. Piso para bônus máximo, teto para volume mínimo, cinco critérios para revisão humana | R$ 0,39 e R$ 0,40 dão resultados distintos
D02 e D09 · FC05 | Sem efeito comercial habilitado | Na consulta, o saldo informado pela publicação limita a oferta. A reserva transacional pertence ao fluxo de pedidos | Recusa explícita pelo motor

Os demais tipos de D01 a D14 constam em Tipo. O motor nega ações sem política implementada. D08 e D11 são exclusivos de simulação. Nenhum desses cálculos habilita cobrança. O escopo atual da feira é São Sebastião, DF, com retirada local sem encargos adicionais. O calendário de exposição usa UTC e exibe horário de Brasília.

## Repetição e armazenamento

Políticas são imutáveis. O início é inclusivo e o fim exclusivo. Sobreposição no mesmo escopo, ciclo, lacuna ou rascunho em operação real bloqueiam o cálculo. A validade de uma decisão é de até cinco minutos, limitada pela política. Os preços usam produtos cruzados inteiros e a operação falha ao exceder o intervalo suportado.

O cálculo de consulta é transitório. O serviço interno RegistrarCalculo permite arquivar um cálculo D04 autorizado sem criar compromisso comercial. Ele bloqueia a revisão no MySQL, verifica novamente identidade, finalidade, revisão, fatos, política, validade e saldo. A intenção por ator e a decisão são únicas. O registro é o próprio efeito. A memória guarda fatos econômicos com IDs opacos, política, parâmetros, razões e resultados. A reprodução exige o conteúdo original e o ID de referência. Não há acesso a esse arquivo pelo navegador. A conta web não grava nem lê a tabela de registros. Não habilitar gravação operacional sem definição de retenção e permissões.

## Laboratório

- `php ferramentas/simular.php` produz JSON determinístico sem conexão com banco. Os números são hipóteses de teste, sem inferência causal.
- `php testes/unidade.php` testa fórmulas, precisão, negativa de efeitos, versionamento e reprodução.
- `php ferramentas/revisar.php --sem-caderno` confere os pacotes e testa PHP, SQL e HTTPS em base descartável. Acrescente `--navegador` com o Chromium preparado conforme o README.
- `php testes/laboratorio.php --mysql-8037` repete a integração com a instalação de referência 8.0.37 selecionada no laboratório.

As tabelas novas são agb_publicacao, com uma revisão liberada por oferta e chave estrangeira composta, e agb_registro_calculo, com intenção, ID da decisão, memória e instante UTC. O segundo registro não constitui pedido ou benefício.
