-- Após 009. Cada pedido existente começa confirmado e conserva sua alocação.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

ALTER TABLE agb_movimento MODIFY tipo ENUM('entrada','perda','venda_externa','saida_pedido') NOT NULL;

CREATE TABLE agb_andamento_pedido (
    pedido BINARY(16) PRIMARY KEY,
    fase ENUM('confirmado','preparo','pronto','entregue','concluido','cancelado') NOT NULL DEFAULT 'confirmado',
    pagamento ENUM('pendente','declarado','estorno_integral') NOT NULL DEFAULT 'pendente',
    versao INT UNSIGNED NOT NULL DEFAULT 1,
    FOREIGN KEY (pedido) REFERENCES agb_pedido(id),
    CHECK (fase <> 'cancelado' OR pagamento='pendente')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO agb_andamento_pedido (pedido) SELECT id FROM agb_pedido;

CREATE TABLE agb_transicao_pedido (
    pedido BINARY(16) NOT NULL,
    versao INT UNSIGNED NOT NULL,
    operacao ENUM('preparar','pronto','saida','pagamento','receber','cancelar','estorno_integral') NOT NULL,
    chave BINARY(16) NOT NULL,
    ator CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    lado ENUM('comprador','banca') NOT NULL,
    instante DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    decisao BINARY(32) NOT NULL,
    memoria MEDIUMBLOB NOT NULL,
    movimento BINARY(16) NULL,
    PRIMARY KEY (pedido, versao),
    UNIQUE KEY transicao_chave (pedido, ator, chave),
    UNIQUE KEY transicao_unica (pedido, operacao),
    UNIQUE KEY transicao_movimento (movimento),
    FOREIGN KEY (pedido) REFERENCES agb_pedido(id),
    FOREIGN KEY (ator) REFERENCES agb_conta(id),
    FOREIGN KEY (movimento) REFERENCES agb_movimento(id),
    CHECK (versao > 1),
    CHECK ((operacao='saida') = (movimento IS NOT NULL))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('010', UNHEX('bc01cc2a6fba0b8cccb4ff10c34b84db555c5a892c3fcc6854c62044a8a3971c'), UTC_TIMESTAMP(6));
