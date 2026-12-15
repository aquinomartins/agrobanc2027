-- Somente na base de homologação. O primeiro uso altera uma linha.
START TRANSACTION;
UPDATE agb_e01_verificacao SET valor = 'FEIRA-02'
 WHERE chave = 'marcador' AND CAST(valor AS BINARY) = 'FEIRA-01';
SELECT ROW_COUNT() AS linhas_alteradas;
COMMIT;
SELECT valor FROM agb_e01_verificacao WHERE chave = 'marcador';
