-- Executar após 001. Uma oferta pode ter várias revisões no mesmo lote.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_oferta (
    id BINARY(16) PRIMARY KEY,
    banca_id BINARY(16) NOT NULL,
    lote_id BINARY(16) NOT NULL,
    KEY oferta_lote (banca_id, lote_id),
    CONSTRAINT oferta_mesma_banca FOREIGN KEY (banca_id, lote_id) REFERENCES agb_lote(banca_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_oferta_revisao (
    oferta_id BINARY(16) NOT NULL,
    revisao INT NOT NULL,
    preco_centavos BIGINT NOT NULL,
    inicio_utc DATETIME(6) NOT NULL,
    fim_utc DATETIME(6) NOT NULL,
    PRIMARY KEY (oferta_id, revisao),
    CONSTRAINT revisao_oferta FOREIGN KEY (oferta_id) REFERENCES agb_oferta(id),
    CONSTRAINT revisao_numero CHECK (revisao > 0),
    CONSTRAINT revisao_preco CHECK (preco_centavos > 0),
    CONSTRAINT revisao_intervalo CHECK (fim_utc > inicio_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('002', UNHEX('b3f226b9ed05d371b138b9b0c914d2ddb1cd8c66aa2ce10203a1dc8b0ee3bf17'), UTC_TIMESTAMP(6));
