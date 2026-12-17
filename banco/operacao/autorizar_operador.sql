-- Procedimento privado e opcional do titular. Não faz parte da instalação.
-- Em uma cópia fora da web, informe os quatro valores após validação independente.
-- O protocolo identifica a aprovação no controle privado, sem nome ou e-mail.
SET @conta = NULL, @chave = NULL, @papel = NULL, @protocolo = NULL;
SET SESSION time_zone = '+00:00';
START TRANSACTION;
INSERT INTO agb_operador (conta, chave, papel, valido_ate, versao)
SELECT c.id, k.id, @papel, UTC_TIMESTAMP() + INTERVAL 30 MINUTE, RANDOM_BYTES(16)
FROM agb_conta c JOIN agb_chave k ON k.conta=c.id
WHERE c.id=@conta AND k.id=@chave AND c.ativa=1 AND k.revogada IS NULL
    AND @papel IN ('acessos','auditoria','privacidade','moderacao','suporte',
        'mecanismo_autor','mecanismo_analista','mecanismo_aprovador','mecanismo_operador')
    AND @protocolo REGEXP '^[a-f0-9]{24}$'
ON DUPLICATE KEY UPDATE chave=@chave, papel=@papel, valido_ate=UTC_TIMESTAMP()+INTERVAL 30 MINUTE,
    versao=RANDOM_BYTES(16), revogado=NULL;
SET @inseridos = ROW_COUNT() > 0;
INSERT INTO agb_evento_acesso (requisicao, ator, papel, acao, recurso, motivo)
SELECT @protocolo, NULL, 'titular_privado', 'autorizar_operador', CONCAT('operador:', @conta), @papel
WHERE @inseridos=1;
COMMIT;
SELECT @inseridos AS autorizacoes;
