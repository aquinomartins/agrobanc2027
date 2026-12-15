<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(dirname(__DIR__));
$grupos = [
    'publico' => ['estilo.css', 'index.php', 'ligacao.php', 'teste.js', 'verificar.php'],
    'privado' => [
        'config.exemplo.php', 'iniciar.php', 'Diagnostico.php', 'Configuracao/Ambiente.php',
        'Persistencia/Conexao.php', 'Http/Falha.php', 'Http/Entrada.php', 'Http/Controlador.php',
        'Acesso/Autorizacao.php', 'Acesso/Sessao.php', 'Auditoria/Registro.php',
        'Aplicacao/Sonda.php', 'Aplicacao/Executar.php', 'Nucleo/Contratos.php', 'Dominio/Medidas.php',
    ],
    'banco' => [
        '01_instalar.sql', '02_trocar.sql', '03_restaurar.sql', 'migracoes/001_fundacao.sql',
        'migracoes/002_revisoes.sql', 'teste/01_ficticios.sql', 'conferir.sql',
    ],
];
$destino = 'entrega';
if (!is_dir($destino)) {
    mkdir($destino, 0750);
}
$exemplo = require 'privado/config.exemplo.php';
foreach (['dominio', 'chave', 'banco', 'usuario', 'senha'] as $campo) {
    if ($exemplo[$campo] !== '') {
        throw new RuntimeException('Configuração preenchida. Entrega interrompida.');
    }
}
$inventario = "Agrobanc E01 · extrair cada pacote separadamente. SQL somente pelo phpMyAdmin.\n";
$somas = [];
foreach ($grupos as $dir => $arquivos) {
    $nome = "$dir-E01.zip";
    $zip = new ZipArchive();
    if ($zip->open("$destino/$nome", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException("Falha em $nome");
    }
    $inventario .= "\n$nome\n";
    foreach ($arquivos as $arquivo) {
        $fonte = "$dir/$arquivo";
        if (realpath($fonte) !== getcwd() . "/$fonte") {
            throw new RuntimeException("Arquivo ausente ou link em $fonte");
        }
        $texto = file_get_contents($fonte);
        if (preg_match('~-----BEGIN .*PRIVATE KEY|(?<![a-f0-9])[a-f0-9]{48}(?![a-f0-9])|://[^/\s]+:[^/\s]+@~i', $texto)
            || preg_match('~[\x22\x27](senha|chave|token|password)[\x22\x27]\s*(?:=>|:)\s*[\x22\x27][^\x22\x27]+[\x22\x27]~i', $texto)) {
            throw new RuntimeException("Possível segredo em $fonte");
        }
        if (str_starts_with($arquivo, 'migracoes/')) {
            [$corpo, $registro] = explode("-- REGISTRO\n", $texto);
            if (!str_contains($registro, hash('sha256', $corpo))) {
                throw new RuntimeException("Hash da migração divergente em $arquivo");
            }
        }
        $inventario .= hash('sha256', $texto) . "  $arquivo\n";
        $zip->addFromString($arquivo, $texto);
        $zip->setMtimeName($arquivo, 1609459200);
    }
    if (!$zip->close() || $zip->open("$destino/$nome", ZipArchive::CHECKCONS) !== true
        || $zip->numFiles !== count($arquivos)) {
        throw new RuntimeException("ZIP inválido em $nome");
    }
    foreach ($arquivos as $arquivo) {
        if ($zip->getFromName($arquivo) !== file_get_contents("$dir/$arquivo")) {
            throw new RuntimeException("Conteúdo divergente em $arquivo");
        }
    }
    $zip->close();
    $somas[] = $nome;
}
file_put_contents("$destino/INVENTARIO.txt", $inventario);
foreach (['privado/config.exemplo.php', 'docs/INSTALACAO.md', 'docs/TESTES.md', 'docs/REVERSAO.md', 'INICIO.html'] as $extra) {
    if (!copy($extra, "$destino/" . basename($extra))) {
        throw new RuntimeException("Anexo ausente em $extra");
    }
    $somas[] = basename($extra);
}
$somas[] = 'INVENTARIO.txt';
$texto = '';
foreach ($somas as $arquivo) {
    $texto .= hash_file('sha256', "$destino/$arquivo") . "  $arquivo\n";
}
file_put_contents("$destino/SHA256.txt", $texto);
echo "OK · lista positiva, exemplo vazio, varredura de padrões, hashes e conteúdo de três ZIPs.\n";
