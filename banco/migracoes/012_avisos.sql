-- Após 011. Preferências, avisos internos e controle de execução.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

ALTER TABLE agb_exposicao ADD KEY exposicao_periodo (ocorrida);
ALTER TABLE agb_pedido ADD KEY pedidos_banca_periodo (banca, criado);
ALTER TABLE agb_movimento ADD KEY movimento_periodo (instante);
ALTER TABLE agb_evento_pedido ADD COLUMN tentativas TINYINT UNSIGNED NOT NULL DEFAULT 0,
    ADD COLUMN adiamento DATETIME(6) NULL;

CREATE TABLE agb_alerta (
    id BINARY(16) PRIMARY KEY,
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    produto BINARY(16) NOT NULL,
    regiao BINARY(16) NOT NULL,
    tipo ENUM('preco','disponibilidade') NOT NULL,
    teto INT UNSIGNED NULL,
    estado ENUM('ativo','pausado','encerrado') NOT NULL DEFAULT 'ativo',
    verificada DATETIME(6) NULL,
    UNIQUE KEY alerta_escolha (conta,produto,regiao,tipo),
    KEY alerta_fila (estado,verificada,id),
    CHECK ((tipo='preco' AND teto IS NOT NULL AND teto BETWEEN 1 AND 100000000) OR (tipo='disponibilidade' AND teto IS NULL)),
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    FOREIGN KEY (produto) REFERENCES agb_produto(id),
    FOREIGN KEY (regiao) REFERENCES agb_regiao(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_preferencia_regiao (
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    regiao BINARY(16) NOT NULL,
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    FOREIGN KEY (regiao) REFERENCES agb_regiao(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_aviso (
    id BINARY(32) PRIMARY KEY,
    numero BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE,
    escopo ENUM('conta','banca') NOT NULL,
    destino CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tipo VARCHAR(40) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    recurso BINARY(16) NOT NULL,
    banca_oferta BINARY(16) NULL,
    alerta BINARY(16) NULL,
    criado DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    expira DATETIME(6) NULL,
    lido DATETIME(6) NULL,
    KEY aviso_caixa (escopo,destino,numero),
    FOREIGN KEY (alerta) REFERENCES agb_alerta(id),
    CHECK ((alerta IS NULL AND banca_oferta IS NULL AND expira IS NULL)
        OR (alerta IS NOT NULL AND banca_oferta IS NOT NULL AND expira IS NOT NULL AND escopo='conta'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_rotina_aviso (
    id TINYINT PRIMARY KEY CHECK (id=1),
    ultima DATETIME(6) NULL,
    duracao_ms INT UNSIGNED NULL,
    tratados INT UNSIGNED NOT NULL DEFAULT 0,
    falhas INT UNSIGNED NOT NULL DEFAULT 0,
    alertas INT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

INSERT INTO agb_rotina_aviso (id) VALUES (1);
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('012', UNHEX('b3b1c810c6afae7b95795e06fe879b18af298b89ba71c97a618fa3e1c20cb710'), UTC_TIMESTAMP(6));
