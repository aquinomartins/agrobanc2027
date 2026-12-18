# E06 · Feira, comparador e lojas

Na feira, escolha a região, o produto e a ordenação. Cada seção reúne os recados das bancas, os cartões e a análise da dupla. Abra o comparador pelo nome do produto ou por **Análise do Agrobanc**. **Ver oferta** abre a loja e destaca o anúncio selecionado. A loja informa quando a revisão procurada mudou ou a oferta ficou indisponível. A primeira entrega da E07 habilita a [conversa com a banca e a cotação](ATENDIMENTO.md).

**Trocar** substitui uma posição. O servidor preserva o outro cartão, a unidade, a variedade, os filtros e a quantidade da compra. O gráfico e o texto se referem à dupla vigente. Em **Mais filtros e preferências**, escolha preço unitário, total pelos pacotes ou próxima retirada. A conta guarda essa escolha. Quem visita a feira pode escolher a estatística neste navegador.

**Salvar** e **Acompanhar banca** usam a conta do comprador. O menu **Favoritos** reúne os anúncios salvos e as bancas acompanhadas. Uma oferta pode ser revista, ficar indisponível ou ser removida da coleção. O seguimento não altera as permissões da loja. O saldo só muda por operações de estoque.

## Roteiro para revisão

1. Em uma base descartável, aplique as migrações e a carga fictícia separada. Em **Recomendadas**, procure açaí e escolha a preferência por sábado. Com Rita a R$ 23 e Ana a R$ 18 por kg, a economia de Ana é R$ 5/kg, ou 21,7% sobre o preço de Rita.
2. Entre com uma conta de comprador. Salve Ana, depois toque em **Trocar** no cartão dela. Confira Rita na mesma posição e Bia a R$ 21/kg na outra. A diferença passa a R$ 2/kg, ou 8,7%. Abra **Favoritos** e confira Ana. Teste remover a oferta e deixar de acompanhar a banca.
3. Toque novamente em **Trocar**. Com Rita mantida e as alternativas já visitadas, Ana reaparece no outro cartão e o ciclo continua. Teste a primeira posição em outra sessão de descoberta. Abra o comparador e a loja. Confira fotos, nome, retirada e seleção ao voltar.
4. Escolha outro dia, preço máximo, unidade ou quantidade. Alterne a ordenação e confira as restrições em ambos os modos. Busque um produto inexistente e confira a opção de limpar os filtros. Desconecte durante uma busca e tente novamente com os mesmos filtros.
5. No laboratório, os casos de ovos com duas bancas e de pera com duas bancas pausam a candidata extra do respectivo grupo. O comparador mostra R$ 4 por dúzia e 20% para os ovos, e R$ 2/kg e 8% para a pera. A loja de Rita tem duas fotos da pera e retirada no sábado.

## Revisões e repetição de uma troca

A sessão de descoberta usa o cookie analítico da feira. O contexto depende da sessão, da família do produto e dos filtros. Guarda o ID vigente e as ofertas vistas durante a janela de até cinco minutos. A busca reavalia as candidatas e renova a descoberta se os fatos econômicos mudarem. As comparações e as decisões anteriores continuam disponíveis na auditoria autorizada.

O POST na rota relativa `feira.php` recebe JSON com `evento=trocar`, `contexto`, `id`, `revisao`, `posicao` (1 ou 2), `mantida`, `substituida`, `chave` aleatória de 32 dígitos hexadecimais e `token` do par. A origem, a sessão e o token são conferidos no servidor. Sob transação, o PHP bloqueia o contexto, confere a revisão e relê as candidatas. A D06 preserva uma oferta e percorre as alternativas elegíveis da outra posição, com bancas e lotes distintos na dupla. Prioriza as alternativas ainda não vistas. Ao completar o ciclo, recomeça pelas alternativas válidas e recalcula com a mesma base de preços da D04. A memória distingue a regra circular da anterior para manter a reprodução das decisões já gravadas. O retorno reúne resultado, par e HTML da mesma revisão usado na listagem.

Um reenvio com a mesma chave e os mesmos dados recupera o efeito enquanto ele for vigente. Uma solicitação concorrente baseada na revisão superada recebe 409. Uma troca sem alternativa conserva o ID. O navegador aplica a resposta somente ao contexto ainda visível. O comprador pode reconciliar uma resposta perdida tocando novamente em **Trocar**. Após uma mudança de condições, a interface retira a análise vencida e oferece atualização.

## Instalação consolidada e retorno

- A E06 usa as migrações 001 a 007. Para instalar a versão atual, siga [WWW.md](WWW.md). Se as migrações até 006 já estiverem conferidas, importe apenas `007_feira.sql` no phpMyAdmin. Confira o registro 007 e o SHA-256. Guarde a exportação anterior em local privado.
- Na conta da feira, acrescente SELECT, INSERT e UPDATE em `agb_descoberta` e SELECT e INSERT em `agb_troca`. As permissões da E05 seguem necessárias.
- Na conta de identidade, acrescente SELECT, INSERT e DELETE em `agb_favorito` e `agb_seguimento`. Conceda SELECT, INSERT e UPDATE da coluna `estatistica` em `agb_preferencia_feira`. Cada conta pode guardar até 200 ofertas e 200 bancas.
- Instale os dois pacotes do mesmo commit conforme o roteiro do domínio. O pacote público acrescenta `pessoal.js`. O privado inclui o renderizador da feira, a descoberta e a coleção da conta. Preserve as duas configurações privadas.
- Para voltar à E05, restaure os dois pacotes anteriores em conjunto, retire `pessoal.js` da raiz e preserve as tabelas e o histórico da migração 007. O retorno da aplicação mantém os dados pessoais e as decisões gravadas.

## Reprodução no laboratório

Execute `php ferramentas/revisar.php --sem-caderno --navegador` com MySQL 8.4. Para MySQL Community 8.0.37, use os mesmos pacotes e `php testes/laboratorio.php --mysql-8037 --navegador`. O laboratório cria HTTPS e bases descartáveis. Os exemplos de credencial só existem durante o teste. Defina `AGROBANC_CAPTURAS` com o caminho de uma pasta existente para guardar as imagens da feira, do comparador e da loja em 320, 360, 390, 637, 768, 1024 e 1440 px. O teste com atraso controla a entrega da resposta no navegador após o processamento real pelo servidor.
