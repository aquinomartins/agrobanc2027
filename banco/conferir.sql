-- Somente leitura. Esperados 001 e 002, sete tabelas InnoDB utf8mb4 e uma linha técnica.
SELECT id, LOWER(HEX(sha256)) AS sha256, aplicada_utc FROM agb_migracao ORDER BY id;
SELECT TABLE_NAME, ENGINE, TABLE_COLLATION FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE() AND LEFT(TABLE_NAME, 4) = 'agb_' ORDER BY TABLE_NAME;
SELECT chave, valor FROM agb_e01_verificacao;
-- Uma linha após a carga fictícia, zero sem a carga.
SELECT b.nome, p.nome AS produto, l.conteudo, p.unidade, r.revisao, r.preco_centavos
FROM agb_oferta_revisao r JOIN agb_oferta o ON r.oferta_id = o.id
JOIN agb_lote l ON o.lote_id = l.id AND o.banca_id = l.banca_id
JOIN agb_produto p ON l.produto_id = p.id JOIN agb_banca b ON l.banca_id = b.id;
