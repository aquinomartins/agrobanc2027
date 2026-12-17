-- Após 014. Revisão de pacotes do simulador administrativo.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

ALTER TABLE agb_operador MODIFY papel ENUM('acessos','suporte','moderacao','privacidade','auditoria',
    'mecanismo_autor','mecanismo_analista','mecanismo_aprovador','mecanismo_operador') NOT NULL;

CREATE TABLE agb_mecanismo_versao (
    id BINARY(16) PRIMARY KEY,
    autor CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    teto SMALLINT UNSIGNED NOT NULL,
    bonus INT UNSIGNED NOT NULL,
    fim BIGINT UNSIGNED NOT NULL,
    resumo BINARY(32) NOT NULL,
    criada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    analista CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    ensaio MEDIUMBLOB NULL,
    aprovador CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    assinatura BINARY(32) NULL,
    parecer VARCHAR(500) NULL,
    FOREIGN KEY (autor) REFERENCES agb_conta(id),
    FOREIGN KEY (analista) REFERENCES agb_conta(id),
    FOREIGN KEY (aprovador) REFERENCES agb_conta(id),
    CHECK (teto<=10000 AND bonus<=100000000),
    CHECK ((analista IS NULL)=(ensaio IS NULL)),
    CHECK ((aprovador IS NULL)=(assinatura IS NULL) AND (aprovador IS NULL)=(parecer IS NULL)),
    CHECK (aprovador IS NULL OR (analista IS NOT NULL AND aprovador<>autor))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_mecanismo_vigente (
    id TINYINT UNSIGNED PRIMARY KEY,
    ativa BINARY(16) NULL,
    anterior BINARY(16) NULL,
    revisao INT UNSIGNED NOT NULL DEFAULT 1,
    CHECK (id=1),
    FOREIGN KEY (ativa) REFERENCES agb_mecanismo_versao(id),
    FOREIGN KEY (anterior) REFERENCES agb_mecanismo_versao(id)
) ENGINE=InnoDB;
INSERT INTO agb_mecanismo_vigente (id) VALUES (1);

CREATE TABLE agb_mecanismo_evento (
    numero BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ator CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    acao ENUM('criar','ensaiar','aprovar','ativar','pausar','reverter') NOT NULL,
    versao BINARY(16) NULL,
    anterior BINARY(16) NULL,
    decisao BINARY(32) NOT NULL,
    memoria MEDIUMBLOB NOT NULL,
    motivo VARCHAR(500) NULL,
    instante DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY (decisao),
    FOREIGN KEY (ator) REFERENCES agb_conta(id),
    FOREIGN KEY (versao) REFERENCES agb_mecanismo_versao(id),
    FOREIGN KEY (anterior) REFERENCES agb_mecanismo_versao(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- REGISTRO
INSERT INTO agb_migracao (id,sha256,aplicada_utc)
VALUES ('015', UNHEX('ce4b2374468cfcfe4a44d102afab5997dc409ad43d1e6828d175e16cc4fbe615'), UTC_TIMESTAMP(6));
