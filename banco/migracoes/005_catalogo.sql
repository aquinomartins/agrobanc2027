-- Após 004. As ofertas anteriores permanecem no banco. A exposição exige aprovação e termos E04.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_regiao (
    id BINARY(16) PRIMARY KEY,
    nome VARCHAR(100) NOT NULL UNIQUE,
    ativa BOOLEAN NOT NULL DEFAULT TRUE,
    CHECK (ativa IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_categoria (
    id BINARY(16) PRIMARY KEY,
    nome VARCHAR(80) NOT NULL UNIQUE,
    unidade VARCHAR(2) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    exige_acucar BOOLEAN NOT NULL,
    CHECK (unidade IN ('g','ml','un') AND exige_acucar IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_produto_referencia (
    produto BINARY(16) PRIMARY KEY,
    categoria BINARY(16) NOT NULL,
    FOREIGN KEY (produto) REFERENCES agb_produto(id),
    FOREIGN KEY (categoria) REFERENCES agb_categoria(id)
) ENGINE=InnoDB;

CREATE TABLE agb_imagem (
    id BINARY(16) PRIMARY KEY,
    banca BINARY(16) NOT NULL,
    bytes MEDIUMBLOB NOT NULL,
    largura SMALLINT UNSIGNED NOT NULL,
    altura SMALLINT UNSIGNED NOT NULL,
    criada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CHECK (largura BETWEEN 1 AND 1280 AND altura BETWEEN 1 AND 1280 AND OCTET_LENGTH(bytes) BETWEEN 1 AND 1000000),
    UNIQUE KEY imagem_banca (banca, id),
    FOREIGN KEY (banca) REFERENCES agb_banca(id)
) ENGINE=InnoDB;

CREATE TABLE agb_banca_perfil (
    banca BINARY(16) PRIMARY KEY,
    regiao BINARY(16) NOT NULL,
    retirada VARCHAR(200) NOT NULL,
    avatar BINARY(16) NULL,
    estado ENUM('pendente','habilitada','suspensa') NOT NULL DEFAULT 'pendente',
    solicitante CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    FOREIGN KEY (banca) REFERENCES agb_banca(id),
    FOREIGN KEY (regiao) REFERENCES agb_regiao(id),
    FOREIGN KEY (solicitante) REFERENCES agb_conta(id),
    FOREIGN KEY (banca, avatar) REFERENCES agb_imagem(banca, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_estoque (
    lote BINARY(16) PRIMARY KEY,
    saldo INT NOT NULL DEFAULT 0,
    FOREIGN KEY (lote) REFERENCES agb_lote(id),
    CHECK (saldo BETWEEN 0 AND 1000000)
) ENGINE=InnoDB;

CREATE TABLE agb_movimento (
    id BINARY(16) PRIMARY KEY,
    lote BINARY(16) NOT NULL,
    autor CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tipo ENUM('entrada','perda','venda_externa') NOT NULL,
    quantidade INT UNSIGNED NOT NULL,
    motivo VARCHAR(160) NOT NULL,
    instante DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CHECK (quantidade > 0),
    KEY movimento_lote (lote, instante, id),
    FOREIGN KEY (lote) REFERENCES agb_lote(id),
    FOREIGN KEY (autor) REFERENCES agb_conta(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_oferta_termos (
    oferta BINARY(16) NOT NULL,
    revisao INT NOT NULL,
    banca BINARY(16) NOT NULL,
    variedade VARCHAR(80) NOT NULL,
    embalagem VARCHAR(80) NOT NULL,
    acucar ENUM('sem','com','nao_informado','nao_aplicavel') NOT NULL,
    ponto VARCHAR(200) NOT NULL,
    ate DATETIME NOT NULL,
    modalidade ENUM('retirada','entrega_a_combinar') NOT NULL,
    capa BINARY(16) NULL,
    foto BINARY(16) NULL,
    PRIMARY KEY (oferta, revisao),
    FOREIGN KEY (oferta, revisao) REFERENCES agb_oferta_revisao(oferta_id, revisao),
    FOREIGN KEY (banca, capa) REFERENCES agb_imagem(banca, id),
    FOREIGN KEY (banca, foto) REFERENCES agb_imagem(banca, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

CREATE TABLE agb_acao_catalogo (
    ator CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    chave BINARY(16) NOT NULL,
    resumo BINARY(32) NOT NULL,
    resposta JSON NOT NULL,
    PRIMARY KEY (ator, chave),
    FOREIGN KEY (ator) REFERENCES agb_conta(id)
) ENGINE=InnoDB;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('005', UNHEX('69cfc2845cfdbea5c8adfb37e143c351ce01eb92dff2c00aa0696f3bf3db8e9d'), UTC_TIMESTAMP(6));
