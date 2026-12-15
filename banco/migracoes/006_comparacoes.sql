-- Após 005. Memória e exposição usam identificadores opacos independentes da conta.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_comparacao (
    id BINARY(32) PRIMARY KEY,
    sessao BINARY(16) NOT NULL,
    memoria MEDIUMBLOB NOT NULL,
    motivos JSON NOT NULL,
    criada DATETIME NOT NULL,
    expira DATETIME NOT NULL,
    KEY comparacao_validade (expira),
    CHECK (expira > criada)
) ENGINE=InnoDB;

CREATE TABLE agb_exposicao (
    comparacao BINARY(32) NOT NULL,
    posicao TINYINT UNSIGNED NOT NULL,
    evento ENUM('visivel','abrir') NOT NULL,
    ocorrida DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (comparacao, posicao, evento),
    CHECK (posicao IN (1,2)),
    FOREIGN KEY (comparacao) REFERENCES agb_comparacao(id)
) ENGINE=InnoDB;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('006', UNHEX('e36a2cb83c1c4ddd87046d459e9e910da1e7e6bfd69fb7542790d96e1fbddf1c'), UTC_TIMESTAMP(6));
