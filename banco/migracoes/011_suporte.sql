-- Após 010. Protocolos e ocorrências são vinculados ao mesmo pedido ou lote.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

ALTER TABLE agb_andamento_pedido DROP CHECK agb_andamento_pedido_chk_1,
    ADD CONSTRAINT andamento_cancelado_sem_pagamento CHECK (fase <> 'cancelado' OR pagamento <> 'declarado');

ALTER TABLE agb_transicao_pedido MODIFY lado ENUM('comprador','banca','suporte') NOT NULL;

CREATE TABLE agb_ocorrencia_estoque (
    id BINARY(16) PRIMARY KEY,
    lote BINARY(16) NOT NULL,
    autor CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    chave BINARY(16) NOT NULL,
    contado INT NOT NULL,
    saldo INT NOT NULL,
    comprometido INT NOT NULL,
    criada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    conferida DATETIME(6) NULL,
    ativa TINYINT GENERATED ALWAYS AS (IF(conferida IS NULL,1,NULL)) STORED,
    UNIQUE KEY ocorrencia_chave (autor, chave),
    UNIQUE KEY ocorrencia_ativa (lote, ativa),
    CHECK (contado>=0 AND saldo>=comprometido AND comprometido>contado),
    FOREIGN KEY (lote) REFERENCES agb_estoque(lote),
    FOREIGN KEY (autor) REFERENCES agb_conta(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_caso (
    id BINARY(16) PRIMARY KEY,
    numero BIGINT UNSIGNED NOT NULL AUTO_INCREMENT UNIQUE,
    pedido BINARY(16) NOT NULL,
    ocorrencia BINARY(16) NULL,
    tipo ENUM('retirada','cancelamento','pagamento','devolucao','falta') NOT NULL,
    status ENUM('aberto','em_atendimento','resolvido') NOT NULL DEFAULT 'aberto',
    responsavel CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    abertura CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    chave BINARY(16) NOT NULL,
    prazo DATETIME NOT NULL,
    criada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    ativo TINYINT GENERATED ALWAYS AS (IF(status='resolvido',NULL,1)) STORED,
    UNIQUE KEY caso_chave (abertura, chave),
    UNIQUE KEY caso_ativo (pedido, tipo, ativo),
    KEY fila_suporte (status, responsavel, prazo, numero),
    FOREIGN KEY (pedido) REFERENCES agb_pedido(id),
    FOREIGN KEY (ocorrencia) REFERENCES agb_ocorrencia_estoque(id),
    FOREIGN KEY (responsavel) REFERENCES agb_conta(id),
    FOREIGN KEY (abertura) REFERENCES agb_conta(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_caso_evento (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    caso BINARY(16) NOT NULL,
    operador CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    lado ENUM('comprador','banca','suporte') NOT NULL,
    acao ENUM('abrir','assumir','comentar','devolver','resolver') NOT NULL,
    chave BINARY(16) NOT NULL,
    desfecho ENUM('orientado','cancelado','estornado','devolucao_avaliada') NULL,
    texto VARCHAR(600) NOT NULL,
    quantidade INT UNSIGNED NULL,
    decisao BINARY(32) NOT NULL,
    memoria MEDIUMBLOB NOT NULL,
    criado DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    UNIQUE KEY caso_evento_chave (caso, operador, chave),
    KEY caso_eventos (caso, id),
    FOREIGN KEY (caso) REFERENCES agb_caso(id),
    FOREIGN KEY (operador) REFERENCES agb_conta(id),
    CHECK ((acao='resolver') = (desfecho IS NOT NULL)),
    CHECK ((acao='devolver') = (quantidade IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_devolucao_quarentena (
    pedido BINARY(16) PRIMARY KEY,
    caso BINARY(16) NOT NULL UNIQUE,
    pacotes INT UNSIGNED NOT NULL,
    criada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    FOREIGN KEY (pedido) REFERENCES agb_pedido(id),
    FOREIGN KEY (caso) REFERENCES agb_caso(id),
    CHECK (pacotes BETWEEN 1 AND 1000000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('011', UNHEX('67a222ca472c2d23f921fe22edae130bc79a4f53dc91107242b3195d5b6c9578'), UTC_TIMESTAMP(6));
