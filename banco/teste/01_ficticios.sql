-- Somente em base limpa de laboratório ou homologação. Nenhuma conta ou credencial.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';
START TRANSACTION;
SET @inicio = UTC_TIMESTAMP(6);
SET @b1 = UUID_TO_BIN(UUID()), @b2 = UUID_TO_BIN(UUID()), @p = UUID_TO_BIN(UUID());
SET @l = UUID_TO_BIN(UUID()), @o = UUID_TO_BIN(UUID());
INSERT INTO agb_banca (id, nome) VALUES (@b1, 'Rita (teste)'), (@b2, 'Ana (teste)');
INSERT INTO agb_produto (id, nome, unidade) VALUES (@p, 'Polpa de açaí', 'g');
INSERT INTO agb_lote (id, banca_id, produto_id, conteudo) VALUES (@l, @b1, @p, 1000);
INSERT INTO agb_oferta (id, banca_id, lote_id) VALUES (@o, @b1, @l);
INSERT INTO agb_oferta_revisao (oferta_id, revisao, preco_centavos, inicio_utc, fim_utc)
VALUES (@o, 1, 2300, @inicio, DATE_ADD(@inicio, INTERVAL 3 DAY));
COMMIT;
