<?php
declare(strict_types=1);

importar('01_instalar');
importar('migracoes/001_fundacao');
importar('migracoes/002_revisoes');
importar('teste/01_ficticios');
importar('conferir');
$pdo->exec('GRANT SELECT, INSERT ON ensaio.agb_e01_verificacao TO sonda@localhost');
$app = new PDO("$dsn;dbname=ensaio", 'sonda', $senha);
recusar(fn() => $app->query('SELECT * FROM agb_banca'), PDOException::class);
recusar(fn() => $app->exec("UPDATE agb_e01_verificacao SET valor='x'"), PDOException::class);
$tabelas = $pdo->query("SELECT COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA=DATABASE() AND ENGINE='InnoDB' AND TABLE_COLLATION LIKE 'utf8mb4%'")->fetchColumn();
conferir($tabelas === 7, 'tabelas InnoDB utf8mb4');
$collations = $pdo->query("SELECT TABLE_COLLATION, COUNT(*) FROM information_schema.TABLES
    WHERE TABLE_SCHEMA = DATABASE() GROUP BY TABLE_COLLATION")->fetchAll(PDO::FETCH_KEY_PAIR);
conferir(($collations['utf8mb4_0900_ai_ci'] ?? 0) === 6 && ($collations['utf8mb4_unicode_ci'] ?? 0) === 1,
    'collations do esquema e da sonda');
$indice = $pdo->query("SELECT COLUMN_NAME FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='agb_lote' AND INDEX_NAME='lote_banca' AND NON_UNIQUE=0
    ORDER BY SEQ_IN_INDEX")->fetchAll(PDO::FETCH_COLUMN);
conferir($indice === ['banca_id', 'id'], 'índice único da banca e do lote');
conferir($pdo->query("SELECT @@session.time_zone = '+00:00' AND inicio_utc = @inicio
    AND TIMESTAMPDIFF(MICROSECOND, inicio_utc, fim_utc) = 259200000000
    FROM agb_oferta_revisao")->fetchColumn() === 1, 'vigência exata de três dias em UTC');
foreach (glob("$lab/banco/migracoes/*.sql") as $arquivo) {
    $q = $pdo->prepare('SELECT LOWER(HEX(sha256)) FROM agb_migracao WHERE id = ?');
    $q->execute([substr(basename($arquivo), 0, 3)]);
    conferir($q->fetchColumn() === hash('sha256', explode("-- REGISTRO\n", file_get_contents($arquivo))[0]), 'registro SQL');
}
conferir($pdo->query("SELECT nome FROM agb_produto")->fetchColumn() === 'Polpa de açaí', 'acentos');
foreach ([
    ['UPDATE agb_lote SET conteudo=0', 3819],
    ["UPDATE agb_produto SET unidade='kg'", 3819],
    ['UPDATE agb_oferta_revisao SET preco_centavos=-1', 3819],
    ['UPDATE agb_oferta_revisao SET fim_utc=inicio_utc', 3819],
    ['INSERT INTO agb_oferta_revisao SELECT * FROM agb_oferta_revisao', 1062],
    ['UPDATE agb_oferta SET banca_id=@b2', 1452],
    ['DELETE FROM agb_lote', 1451],
] as [$sql, $motivo]) {
    try {
        $pdo->exec($sql);
        throw new RuntimeException('Restrição ignorada');
    } catch (PDOException $e) {
        conferir($e->errorInfo[1] === $motivo, "restrição $motivo");
    }
}
$pdo->beginTransaction();
$pdo->exec("INSERT INTO agb_e01_verificacao VALUES ('ensaio', '🥚')");
conferir($app->query('SELECT COUNT(*) FROM agb_e01_verificacao')->fetchColumn() === 1, 'isolamento');
$app->exec('SET SESSION innodb_lock_wait_timeout = 1');
$disputa = $app->prepare('INSERT INTO agb_e01_verificacao (chave, valor) VALUES (?, ?)');
try {
    $disputa->execute(['ensaio', 'segunda conexão']);
    throw new RuntimeException('A segunda conexão ignorou o bloqueio da chave.');
} catch (PDOException $e) {
    conferir($e->errorInfo[1] === 1205, 'espera pelo bloqueio InnoDB');
}
$pdo->rollBack();
$app->beginTransaction();
$disputa->execute(['ensaio', 'segunda conexão']);
conferir($disputa->rowCount() === 1, 'chave liberada após rollback');
$app->rollBack();
echo "OK · Collations, índice composto, datas UTC e bloqueio concorrente com liberação após rollback.\n";
foreach (['02_trocar' => 'FEIRA-02', '03_restaurar' => 'FEIRA-01'] as $arquivo => $valor) {
    importar($arquivo);
    importar($arquivo);
    conferir($app->query('SELECT valor FROM agb_e01_verificacao')->fetchColumn() === $valor, 'repetição');
}
echo "OK · F07 · 7 tabelas, 2 migrações, carga, 7 restrições, privilégios, isolamento e repetição.\n";
