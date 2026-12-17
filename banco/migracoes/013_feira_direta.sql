-- Após 012. Dispositivos lembrados e classificação por banca.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

ALTER TABLE agb_dispositivo
    ADD COLUMN lembranca BINARY(32) NULL,
    ADD COLUMN lembrar_ate DATETIME NULL,
    ADD CONSTRAINT dispositivo_lembranca CHECK ((lembranca IS NULL)=(lembrar_ate IS NULL));

INSERT INTO agb_regiao (id,nome)
SELECT UNHEX('98679eb0a7f643f1a7c602d529cb4b03'),'Região a definir'
WHERE NOT EXISTS (SELECT 1 FROM agb_regiao WHERE nome='Região a definir');

INSERT INTO agb_categoria (id,nome,unidade,exige_acucar)
SELECT UNHEX(SUBSTRING(SHA2(CONCAT('agrobanc:categoria:',novas.nome),256),1,32)),novas.nome,novas.unidade,novas.acucar
FROM (
    SELECT 'Frutas e hortaliças' AS nome,'g' AS unidade,0 AS acucar
    UNION ALL SELECT 'Polpas','g',1
    UNION ALL SELECT 'Ovos','un',0
    UNION ALL SELECT 'Bebidas','ml',0
    UNION ALL SELECT 'Outros por peso','g',0
    UNION ALL SELECT 'Outros por volume','ml',0
    UNION ALL SELECT 'Outros por unidade','un',0
) novas WHERE NOT EXISTS (SELECT 1 FROM agb_categoria c WHERE c.nome=novas.nome);

CREATE TABLE agb_classificacao_banca (
    banca BINARY(16) NOT NULL,
    produto BINARY(16) NOT NULL,
    categoria BINARY(16) NOT NULL,
    origem ENUM('sugerida','confirmada') NOT NULL,
    PRIMARY KEY (banca,produto),
    FOREIGN KEY (banca) REFERENCES agb_banca(id),
    FOREIGN KEY (produto) REFERENCES agb_produto(id),
    FOREIGN KEY (categoria) REFERENCES agb_categoria(id)
) ENGINE=InnoDB;

UPDATE agb_banca_perfil SET estado='habilitada' WHERE estado='pendente';
-- REGISTRO
INSERT INTO agb_migracao (id,sha256,aplicada_utc)
VALUES ('013', UNHEX('9f7fd88a965c3bd02a5fbd495170909e048ae2a52ee69ccf45caac0bb46b55a0'), UTC_TIMESTAMP(6));
