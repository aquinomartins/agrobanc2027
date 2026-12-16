-- Após 007. A conversa pertence ao comprador e à banca da oferta.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_conversa (
    id BINARY(16) PRIMARY KEY,
    numero BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE,
    comprador CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    oferta BINARY(16) NOT NULL,
    ultima INT UNSIGNED NOT NULL DEFAULT 0,
    criada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY comprador_oferta (comprador, oferta),
    KEY caixa_comprador (comprador, numero),
    KEY caixa_banca (oferta, numero),
    FOREIGN KEY (comprador) REFERENCES agb_conta(id),
    FOREIGN KEY (oferta) REFERENCES agb_oferta(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_mensagem (
    conversa BINARY(16) NOT NULL,
    numero INT UNSIGNED NOT NULL,
    autor CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    lado ENUM('comprador','banca') NOT NULL,
    nome VARCHAR(100) NOT NULL,
    texto VARCHAR(2000) NOT NULL,
    chave BINARY(16) NOT NULL,
    decisao BINARY(32) NOT NULL,
    enviada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    PRIMARY KEY (conversa, numero),
    UNIQUE KEY mensagem_envio (conversa, autor, chave),
    CHECK (numero > 0 AND CHAR_LENGTH(TRIM(texto)) > 0),
    FOREIGN KEY (conversa) REFERENCES agb_conversa(id),
    FOREIGN KEY (autor) REFERENCES agb_conta(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('008', UNHEX('f43434d81a5fa9eb254d0808179df4c6af495e657eff6c793c3a84e272953daf'), UTC_TIMESTAMP(6));
