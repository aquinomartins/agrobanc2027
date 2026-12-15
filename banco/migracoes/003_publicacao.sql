-- Após 002. Nenhuma oferta existente é publicada automaticamente.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_publicacao (
    oferta_id BINARY(16) PRIMARY KEY,
    revisao INT NOT NULL,
    liberada BOOLEAN NOT NULL DEFAULT FALSE,
    retirada_utc DATETIME NOT NULL,
    saldo INT NOT NULL DEFAULT 0,
    minimo INT NOT NULL DEFAULT 1,
    recado VARCHAR(240) NOT NULL,
    CONSTRAINT publicacao_estado CHECK (liberada IN (0,1)),
    CONSTRAINT publicacao_quantidades CHECK (saldo >= 0 AND minimo > 0),
    CONSTRAINT publicacao_revisao FOREIGN KEY (oferta_id, revisao)
        REFERENCES agb_oferta_revisao(oferta_id, revisao),
    KEY ativas (liberada, retirada_utc, oferta_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Registro interno de cálculo solicitado. Não cria reserva, pedido ou lançamento.
CREATE TABLE agb_registro_calculo (
    intencao BINARY(32) PRIMARY KEY,
    decisao BINARY(32) NOT NULL UNIQUE,
    memoria MEDIUMBLOB NOT NULL,
    registrada_utc DATETIME(6) NOT NULL
) ENGINE=InnoDB;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('003', UNHEX('f28b23c7602247d5c4bfeabacbed7956e4529d8748d85935971a9145e47b5f61'), UTC_TIMESTAMP(6));
