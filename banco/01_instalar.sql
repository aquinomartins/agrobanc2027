-- Agrobanc E01. Selecione a base VAZIA de homologação no phpMyAdmin.
-- Importe uma única vez. Não redefine tabelas existentes. Salve em UTF-8.
SET NAMES utf8mb4;
CREATE TABLE agb_e01_verificacao (
    chave VARCHAR(48) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    valor VARCHAR(80) NOT NULL,
    PRIMARY KEY (chave)
) ENGINE=InnoDB DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
INSERT INTO agb_e01_verificacao (chave, valor) VALUES ('marcador','FEIRA-01');
