-- E03. Aplicar após 003, em base conferida. Sem usuários ou senhas predefinidos.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';

CREATE TABLE agb_conta (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL UNIQUE,
    nome VARCHAR(80) NOT NULL,
    senha VARCHAR(255) CHARACTER SET ascii NOT NULL,
    ativa BOOLEAN NOT NULL DEFAULT TRUE,
    geracao INT UNSIGNED NOT NULL DEFAULT 1,
    verificada DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    CHECK (ativa IN (0,1) AND CHAR_LENGTH(TRIM(nome)) > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_codigo (
    resumo BINARY(32) PRIMARY KEY,
    email VARCHAR(254) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    finalidade ENUM('cadastro','recuperar') NOT NULL,
    expira DATETIME NOT NULL,
    UNIQUE KEY contato (email, finalidade),
    KEY validade (expira)
) ENGINE=InnoDB;

CREATE TABLE agb_dispositivo (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    resumo BINARY(32) NOT NULL UNIQUE,
    geracao INT UNSIGNED NOT NULL,
    criado DATETIME NOT NULL,
    visto DATETIME NOT NULL,
    revogado DATETIME NULL,
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    KEY sessoes (conta, revogado, visto)
) ENGINE=InnoDB;

CREATE TABLE agb_chave (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    credencial VARBINARY(1023) NOT NULL UNIQUE,
    publica VARBINARY(2048) NOT NULL,
    contador BIGINT UNSIGNED NOT NULL,
    sincronizavel BOOLEAN NOT NULL,
    nome VARCHAR(48) NOT NULL,
    criada DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    uso DATETIME NULL,
    revogada DATETIME NULL,
    UNIQUE KEY titular (conta, id),
    FOREIGN KEY (conta) REFERENCES agb_conta(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_membro (
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    banca BINARY(16) NOT NULL,
    papel ENUM('titular','atendente') NOT NULL,
    ativo BOOLEAN NOT NULL DEFAULT TRUE,
    PRIMARY KEY (conta, banca),
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    FOREIGN KEY (banca) REFERENCES agb_banca(id)
) ENGINE=InnoDB;

CREATE TABLE agb_operador (
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    chave CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    papel ENUM('acessos','suporte','moderacao','privacidade','auditoria') NOT NULL,
    valido_ate DATETIME NOT NULL,
    versao BINARY(16) NOT NULL,
    revogado DATETIME NULL,
    FOREIGN KEY (conta, chave) REFERENCES agb_chave(conta, id)
) ENGINE=InnoDB;

CREATE TABLE agb_limite (
    referencia BINARY(32) NOT NULL,
    janela INT UNSIGNED NOT NULL,
    tentativas INT UNSIGNED NOT NULL,
    PRIMARY KEY (referencia, janela),
    KEY limpeza (janela)
) ENGINE=InnoDB;

CREATE TABLE agb_evento_acesso (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    instante DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
    requisicao CHAR(24) CHARACTER SET ascii NOT NULL,
    ator CHAR(32) CHARACTER SET ascii NULL,
    papel VARCHAR(24) NOT NULL,
    acao VARCHAR(48) NOT NULL,
    recurso VARCHAR(64) NOT NULL,
    motivo VARCHAR(48) NOT NULL,
    KEY trilha (ator, instante),
    KEY correlacao (requisicao)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE agb_direito (
    id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    conta CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    tipo ENUM('acesso','correcao','exclusao','oposicao','portabilidade','revisao') NOT NULL,
    criado DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    responsavel CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NULL,
    justificativa VARCHAR(500) NULL,
    resposta VARCHAR(1000) NULL,
    respondido DATETIME NULL,
    FOREIGN KEY (conta) REFERENCES agb_conta(id),
    FOREIGN KEY (responsavel) REFERENCES agb_conta(id),
    KEY pendencias (respondido, criado)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- REGISTRO
INSERT INTO agb_migracao (id, sha256, aplicada_utc)
VALUES ('004', UNHEX('9b7e32bf7ae28fa4689b7ef6053726c2bef9344df1ecc8f25fe4645c3c3dfb1f'), UTC_TIMESTAMP(6));
