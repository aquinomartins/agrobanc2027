-- Após 006. Descoberta anônima e coleção pessoal têm titulares distintos.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_descoberta (
    contexto BINARY(32) PRIMARY KEY,
    assinatura BINARY(32) NOT NULL,
    atual BINARY(32) NOT NULL,
    vistas JSON NOT NULL,
    expira DATETIME NOT NULL,
    FOREIGN KEY (atual) REFERENCES agb_comparacao(id)
) ENGINE=InnoDB;

CREATE TABLE agb_troca (
    contexto BINARY(32) NOT NULL,
    chave BINARY(16) NOT NULL,
    pedido BINARY(32) NOT NULL,
    decisao BINARY(32) NOT NULL,
    resultado ENUM('trocada','sem_alternativa') NOT NULL,
    par BINARY(32) NOT NULL,
    PRIMARY KEY (contexto,chave),
    FOREIGN KEY (contexto) REFERENCES agb_descoberta(contexto),
    FOREIGN KEY (decisao) REFERENCES agb_comparacao(id),
    FOREIGN KEY (par) REFERENCES agb_comparacao(id)
) ENGINE=InnoDB;

CREATE TABLE agb_favorito (
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    oferta BINARY(16) NOT NULL,
    revisao INT UNSIGNED NOT NULL,
    decisao BINARY(32) NOT NULL,
    PRIMARY KEY (conta,oferta),
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    FOREIGN KEY (oferta) REFERENCES agb_oferta(id)
) ENGINE=InnoDB;

CREATE TABLE agb_seguimento (
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    banca BINARY(16) NOT NULL,
    decisao BINARY(32) NOT NULL,
    PRIMARY KEY (conta,banca),
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    FOREIGN KEY (banca) REFERENCES agb_banca(id)
) ENGINE=InnoDB;

CREATE TABLE agb_preferencia_feira (
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    estatistica ENUM('unitario','total','retirada') NOT NULL,
    FOREIGN KEY (conta) REFERENCES agb_conta(id)
) ENGINE=InnoDB;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('007', UNHEX('3fda3e0544b48ea609574d4656134d5d27a3bef1faf68bf769f832f4cc61c297'), UTC_TIMESTAMP(6));
