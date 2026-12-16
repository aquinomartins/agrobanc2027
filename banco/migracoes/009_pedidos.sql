-- Após 008. O saldo físico inclui pacotes comprometidos até a saída ou liberação.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

ALTER TABLE agb_estoque
    ADD COLUMN comprometido INT NOT NULL DEFAULT 0,
    ADD CONSTRAINT estoque_comprometido CHECK (comprometido BETWEEN 0 AND saldo);

CREATE TABLE agb_venda_direta (
    oferta BINARY(16) NOT NULL,
    revisao INT NOT NULL,
    PRIMARY KEY (oferta, revisao),
    FOREIGN KEY (oferta, revisao) REFERENCES agb_oferta_termos(oferta, revisao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_intencao (
    id BINARY(16) PRIMARY KEY,
    comprador CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    chave BINARY(16) NOT NULL,
    solicitacao BINARY(32) NOT NULL,
    oferta BINARY(16) NOT NULL,
    revisao INT NOT NULL,
    termos MEDIUMBLOB NOT NULL,
    resumo BINARY(32) NOT NULL,
    preco_decisao BINARY(32) NOT NULL,
    expira DATETIME NOT NULL,
    UNIQUE KEY intencao_chave (comprador, chave),
    KEY intencao_validade (expira),
    FOREIGN KEY (comprador) REFERENCES agb_conta(id),
    FOREIGN KEY (oferta, revisao) REFERENCES agb_oferta_revisao(oferta_id, revisao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_pedido (
    id BINARY(16) PRIMARY KEY,
    numero BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE,
    intencao BINARY(16) NOT NULL UNIQUE,
    comprador CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    banca BINARY(16) NOT NULL,
    comparacao BINARY(32) NULL,
    origem ENUM('direta','comparacao','indeterminada') NOT NULL,
    decisao BINARY(32) NOT NULL UNIQUE,
    memoria MEDIUMBLOB NOT NULL,
    incentivo BINARY(32) NOT NULL,
    memoria_incentivo MEDIUMBLOB NOT NULL,
    criado DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    KEY pedidos_comprador (comprador, numero),
    KEY pedidos_banca (banca, numero),
    CHECK ((origem='comparacao') = (comparacao IS NOT NULL)),
    FOREIGN KEY (intencao) REFERENCES agb_intencao(id),
    FOREIGN KEY (comprador) REFERENCES agb_conta(id),
    FOREIGN KEY (banca) REFERENCES agb_banca(id),
    FOREIGN KEY (comparacao) REFERENCES agb_comparacao(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_compromisso (
    pedido BINARY(16) PRIMARY KEY,
    lote BINARY(16) NOT NULL,
    pacotes INT NOT NULL,
    estado ENUM('ativo','baixado','liberado') NOT NULL DEFAULT 'ativo',
    KEY compromissos_lote (lote, estado),
    CHECK (pacotes BETWEEN 1 AND 1000000),
    FOREIGN KEY (pedido) REFERENCES agb_pedido(id),
    FOREIGN KEY (lote) REFERENCES agb_estoque(lote)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_evento_pedido (
    id BINARY(16) PRIMARY KEY,
    pedido BINARY(16) NOT NULL,
    tipo VARCHAR(40) CHARACTER SET ascii NOT NULL,
    criado DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    processado DATETIME(6) NULL,
    UNIQUE KEY pedido_evento (pedido, tipo),
    KEY eventos_pendentes (processado, criado, id),
    FOREIGN KEY (pedido) REFERENCES agb_pedido(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('009', UNHEX('d6817e65f32dd16f81b41c20f4f9e72be4189ccd7df04afd3c55ddf07c8b034b'), UTC_TIMESTAMP(6));
