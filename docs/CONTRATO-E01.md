# Contrato revisado da sonda E01.1 · F08, O02, S05

Página GET index.php, arquivos locais e POST verificar.php. Apenas HTTPS, host configurado e Origin exata, sem compartilhamento entre origens. X-Agrobanc igual a E01, Content-Type application/json (opcional charset UTF-8), máximo de 1024 bytes, objeto sem campos extras. A sessão usa cookie __Host-AgrobancE01, Secure, HttpOnly, SameSite Strict, caminho /, sem domínio, modo estrito. Não guardar chaves, sessão ou tokens em URL, armazenamento persistente ou relatório.

Entrada JSON | Ator e condição | Saída HTTP 200
---|---|---
`{"acao":"preparar"}` | Navegador da origem permitida. Inicia sessão anônima | csrf aleatório de 64 caracteres hexadecimais
`{"acao":"entrar","chave":"<48 hex minúsculos>"}` | Visitante com X-CSRF-Token da preparação e chave temporária válida | iniciada true, novo csrf e novo identificador de sessão
`{"acao":"testar"}` | Operador do ensaio, X-CSRF-Token renovado e permissão testar na sonda | versao E01.1, marcador, itens, extras, ok
`{"acao":"sair"}` | Mesmo escopo, token renovado e permissão sair | saiu true, cookie expirado e sessão destruída

Cada resposta tem codigo e requisicaoId hexadecimal de 24 posições, também enviado em X-Request-ID. Cache privado desativado. O cliente preserva o token somente em memória. A configuração expira em 48 h pelo mtime. A sessão autenticada expira após 5 minutos ociosos ou 10 minutos absolutos. Trocar a chave invalida o selo. Após cinco chaves incorretas na mesma sessão, uma nova tentativa recebe 429 por até um minuto. Este limite não substitui a restrição externa do subdomínio.

```json
{"codigo":"sessao","requisicaoId":"<id>","erro":"Sessão ausente. Confira os cookies e entre novamente."}
```

400 contrato inválido, 401 sessão ausente ou expirada, 403 origem/HTTPS/chave/janela/CSRF/permissão, 405 método, 422 formato da chave, 429 tentativas, 503 configuração, indisponibilidade ou diagnóstico pendente. Erros simples trazem erro acionável sem exceção interna. Um diagnóstico iniciado retorna itens mesmo em 503, com nome e texto fixos e ok booleano. Marcador admite FEIRA-01, FEIRA-02 ou null se indisponível. extras lista extensões opcionais ausentes. A página apresenta os itens e o ID de suporte mesmo sob pendência. Somente oito itens válidos produzem ok true. A gravação técnica aleatória é desfeita na mesma chamada e conferida depois do rollback.

## Limite da etapa

Não há listagem, filtros, paginação, cadastro ou mutação comercial. Portanto ainda não há contratos HTTP de revisão, 404 de recurso comercial ou 409 de idempotência. Quando habilitados, exigirão sessão de conta, revisão, unidade, validade, escopo e chave idempotente por ator/operação/conteúdo, com revalidação transacional. A sonda não concede papéis de conta. Testes em testes/http.php e testes/navegador.php.
