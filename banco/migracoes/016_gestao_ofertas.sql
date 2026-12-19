-- Dados opcionais da revisão e retirada definitiva do catálogo ativo.
CREATE TABLE agb_oferta_catalogo (
    oferta BINARY(16) NOT NULL,
    revisao INT NOT NULL,
    categoria BINARY(16) NULL,
    nome VARCHAR(120) NULL,
    PRIMARY KEY (oferta, revisao),
    FOREIGN KEY (oferta, revisao) REFERENCES agb_oferta_revisao(oferta_id, revisao),
    FOREIGN KEY (categoria) REFERENCES agb_categoria(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_oferta_arquivada (
    oferta BINARY(16) PRIMARY KEY,
    instante DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (oferta) REFERENCES agb_oferta(id)
) ENGINE=InnoDB;
-- REGISTRO
INSERT INTO agb_migracao (id,sha256,aplicada_utc)
VALUES ('016', UNHEX('f999bdb631caa5e5665993e7e242f2eb7a740aeb6072ef20343ecb7bd262edf3'), UTC_TIMESTAMP(6));
