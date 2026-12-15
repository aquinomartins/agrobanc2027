-- Base nova. DDL faz commit implícito. Pare no primeiro erro.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_migracao (
    id CHAR(3) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    sha256 BINARY(32) NOT NULL,
    aplicada_utc DATETIME(6) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_banca (
    id BINARY(16) PRIMARY KEY,
    nome VARCHAR(100) NOT NULL,
    CONSTRAINT banca_nome CHECK (CHAR_LENGTH(TRIM(nome)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_produto (
    id BINARY(16) PRIMARY KEY,
    nome VARCHAR(120) NOT NULL,
    unidade VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    CONSTRAINT produto_nome CHECK (CHAR_LENGTH(TRIM(nome)) > 0),
    CONSTRAINT produto_unidade CHECK (unidade IN ('g', 'ml', 'un')),
    UNIQUE KEY produto_base (nome, unidade)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_lote (
    id BINARY(16) PRIMARY KEY,
    banca_id BINARY(16) NOT NULL,
    produto_id BINARY(16) NOT NULL,
    conteudo BIGINT NOT NULL,
    CONSTRAINT lote_conteudo CHECK (conteudo > 0),
    UNIQUE KEY lote_banca (banca_id, id),
    KEY lote_produto (produto_id, banca_id),
    CONSTRAINT lote_da_banca FOREIGN KEY (banca_id) REFERENCES agb_banca(id),
    CONSTRAINT lote_do_produto FOREIGN KEY (produto_id) REFERENCES agb_produto(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('001', UNHEX('a65402972e732bb62b4db4893a99b981f3098fa474b0a667e03b74daf338b994'), UTC_TIMESTAMP(6));
