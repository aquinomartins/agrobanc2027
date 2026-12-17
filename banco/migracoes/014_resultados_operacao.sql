-- Após 013. Contagem de consultas por dia, região e produto, sem identificação do visitante.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_busca_abastecimento (
    dia DATE NOT NULL,
    regiao BINARY(16) NOT NULL,
    produto BINARY(16) NOT NULL,
    zero BIGINT UNSIGNED NOT NULL DEFAULT 0,
    uma BIGINT UNSIGNED NOT NULL DEFAULT 0,
    varias BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sem_estoque BIGINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (dia, regiao, produto),
    FOREIGN KEY (regiao) REFERENCES agb_regiao(id),
    FOREIGN KEY (produto) REFERENCES agb_produto(id),
    CHECK (sem_estoque <= zero)
) ENGINE=InnoDB;
-- REGISTRO
INSERT INTO agb_migracao (id,sha256,aplicada_utc)
VALUES ('014', UNHEX('2c1c23226397946d22ce8450ed4d27a7e6d6495cdd84a3048c7b362129046238'), UTC_TIMESTAMP(6));
