-- Execute na base isolada de apresentação, após registrar uma chave no domínio da demonstração.
SET SESSION time_zone = '+00:00';
START TRANSACTION;
SET @conta_demo = (
    SELECT id FROM agb_conta
    WHERE email='auditoria-demo@example.invalid' AND nome='Administração Agrobanc' AND ativa=1
        AND EXISTS (SELECT 1 FROM agb_regiao WHERE nome='São Sebastião, DF · Demonstração')
);
SET @chave_demo = (
    SELECT MIN(id) FROM agb_chave
    WHERE conta=@conta_demo AND revogada IS NULL
    HAVING COUNT(*)=1
);
SET @validade_demo = UTC_TIMESTAMP() + INTERVAL 7 DAY;

INSERT INTO agb_operador (conta,chave,papel,valido_ate,versao)
SELECT @conta_demo,@chave_demo,'auditoria',@validade_demo,RANDOM_BYTES(16)
WHERE @chave_demo IS NOT NULL
ON DUPLICATE KEY UPDATE chave=@chave_demo,papel='auditoria',valido_ate=@validade_demo,
    versao=RANDOM_BYTES(16),revogado=NULL;
SET @autorizacoes_demo = ROW_COUNT() > 0;

INSERT INTO agb_evento_acesso (requisicao,ator,papel,acao,recurso,motivo)
SELECT LOWER(HEX(RANDOM_BYTES(12))),NULL,'titular_privado','autorizar_operador',CONCAT('operador:',@conta_demo),'auditoria'
WHERE @autorizacoes_demo=1;
COMMIT;
SELECT @autorizacoes_demo AS autorizacoes, IF(@autorizacoes_demo=1,@validade_demo,NULL) AS validade_utc;
