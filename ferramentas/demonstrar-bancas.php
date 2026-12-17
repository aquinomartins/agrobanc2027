<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(dirname(__DIR__));

// Dados fictícios exclusivamente para base de demonstração vazia.
function idDemo(string $nome): string
{
    return substr(hash('sha256', 'agrobanc-e04:' . $nome), 0, 32);
}
function valorDemo(mixed $valor): string
{
    if (is_int($valor)) {
        return (string)$valor;
    }
    if (is_string($valor) && ($valor[0] ?? '') === '@') {
        return $valor;
    }
    if (is_array($valor)) {
        return 'UNHEX(' . valorDemo($valor[0]) . ')';
    }
    return $valor === null ? 'NULL' : "'" . str_replace("'", "''", $valor) . "'";
}
function inserirDemo(string $tabela, string $campos, array $dados): void
{
    echo 'INSERT INTO ' . $tabela . ' (' . $campos . ') SELECT '
        . implode(', ', array_map(valorDemo(...), $dados)) . " WHERE @e04_base_vazia=1;\n";
}

function fotoDemo(string $arquivo, string $tipo, string $slug, array $banca): array
{
    $bytes = file_get_contents("testes/recursos/$arquivo.webp");
    [$w,$h] = getimagesizefromstring($bytes);
    $id = [idDemo("imagem-$tipo-$slug")];
    echo "SET @foto_demo = UNHEX('" . bin2hex($bytes) . "');\n";
    inserirDemo('agb_imagem', 'id,banca,bytes,largura,altura', [$id,$banca,'@foto_demo',$w,$h]);
    return $id;
}

echo <<<'SQL'
-- Somente para base descartável de demonstração após 001 a 005. Sem login de teste.
-- Em uma base com bancas, produtos, contas ou regiões, os INSERTs são ignorados.
SET NAMES utf8mb4;
SET SESSION time_zone = '+00:00';
START TRANSACTION;
SET @e04_base_vazia = (
    (SELECT COUNT(*) FROM agb_migracao WHERE id IN ('001','002','003','004','005'))=5
    AND NOT EXISTS (SELECT 1 FROM agb_banca)
    AND NOT EXISTS (SELECT 1 FROM agb_produto)
    AND NOT EXISTS (SELECT 1 FROM agb_conta)
    AND NOT EXISTS (SELECT 1 FROM agb_regiao WHERE id<>UNHEX('98679eb0a7f643f1a7c602d529cb4b03'))
);
SET @agora=UTC_TIMESTAMP(6);
SET @sexta=DATE_ADD(UTC_DATE(), INTERVAL (7 + MOD(11 - WEEKDAY(UTC_DATE()), 7)) DAY) + INTERVAL 17 HOUR;
SET @sabado=@sexta + INTERVAL 19 HOUR;
SET @fimSexta=@sexta + INTERVAL 3 HOUR, @fimSabado=@sabado + INTERVAL 3 HOUR;
SET @limiteSexta=@sexta - INTERVAL 1 HOUR, @limiteSabado=@sabado - INTERVAL 1 HOUR;
SQL;
echo "\n";

$regiao = [idDemo('regiao')];
inserirDemo('agb_regiao', 'id,nome', [$regiao, 'São Sebastião, DF · Demonstração']);
$vendedores = ['rita' => 'Rita', 'ana' => 'Ana', 'bia' => 'Bia', 'joao' => 'João', 'lia' => 'Lia', 'ines' => 'Inês'];
foreach ($vendedores as $slug => $nome) {
    $conta = idDemo("conta-$slug");
    $banca = [idDemo("banca-$slug")];
    inserirDemo('agb_conta', 'id,email,nome,senha,ativa', [$conta, "$slug@example.invalid", $nome, '!', 0]);
    inserirDemo('agb_banca', 'id,nome', [$banca, $nome]);
    inserirDemo('agb_banca_perfil', 'banca,regiao,retirada,estado,solicitante',
        [$banca, $regiao, 'Ponto fictício da feira', 'habilitada', $conta]);
}
$tipos = [
    'acai' => ['Polpas de fruta', 'Polpa de açaí', 'g', 1000, 1, [['rita', 2300, true], ['ana', 1800, false], ['bia', 2100, false]]],
    'ovos' => ['Ovos de demonstração', 'Ovos caipiras', 'un', 12, 0, [['joao', 2000, true], ['lia', 1600, false], ['ines', 1800, false]]],
    'pera' => ['Frutas frescas', 'Pera Williams', 'g', 1000, 0, [['rita', 2300, true], ['ana', 2500, false], ['joao', 2400, true]]],
];
foreach ($tipos as $tipo => [$categoria, $nome, $unidade, $conteudo, $acucar, $ofertas]) {
    $c = [idDemo("categoria-$tipo")];
    $p = [idDemo("produto-$tipo")];
    inserirDemo('agb_categoria', 'id,nome,unidade,exige_acucar', [$c, $categoria, $unidade, $acucar]);
    inserirDemo('agb_produto', 'id,nome,unidade', [$p, $nome, $unidade]);
    inserirDemo('agb_produto_referencia', 'produto,categoria', [$p, $c]);
    foreach ($ofertas as [$slug, $preco, $sabado]) {
        $b = [idDemo("banca-$slug")];
        $arquivo = ['acai-ana' => 'acai-caixa', 'ovos-lia' => 'ovos-claros', 'pera-ana' => 'pera-caixa']["$tipo-$slug"] ?? $tipo;
        $i = fotoDemo($arquivo, $tipo, $slug, $b);
        $segunda = "$tipo-$slug" === 'pera-rita' ? fotoDemo('pera-segunda', $tipo, 'rita-2', $b) : null;
        $l = [idDemo("lote-$tipo-$slug")];
        $o = [idDemo("oferta-$tipo-$slug")];
        $conta = idDemo("conta-$slug");
        inserirDemo('agb_lote', 'id,banca_id,produto_id,conteudo', [$l, $b, $p, $conteudo]);
        inserirDemo('agb_estoque', 'lote,saldo', [$l, 20]);
        inserirDemo('agb_movimento', 'id,lote,autor,tipo,quantidade,motivo',
            [[idDemo("movimento-$tipo-$slug")], $l, $conta, 'entrada', 20, 'Carga fictícia de demonstração']);
        inserirDemo('agb_oferta', 'id,banca_id,lote_id', [$o, $b, $l]);
        inserirDemo('agb_oferta_revisao', 'oferta_id,revisao,preco_centavos,inicio_utc,fim_utc',
            [$o, 1, $preco, '@agora', $sabado ? '@limiteSabado' : '@limiteSexta']);
        inserirDemo('agb_oferta_termos', 'oferta,revisao,banca,variedade,embalagem,acucar,ponto,ate,modalidade,capa,foto',
            [$o, 1, $b, ['acai' => 'Açaí', 'ovos' => 'Caipira', 'pera' => 'Williams'][$tipo],
                ['acai' => $slug === 'ana' ? 'Caixa' : 'Pacote', 'ovos' => 'Cartela', 'pera' => 'Saco'][$tipo],
                $acucar ? ($slug === 'rita' ? 'sem' : 'nao_informado') : 'nao_aplicavel', 'Ponto fictício da feira',
                $sabado ? '@fimSabado' : '@fimSexta', 'retirada', $i, $segunda]);
        $recado = [
            'acai-rita' => 'Polpa de açaí de 1 kg, sem açúcar.', 'acai-ana' => 'Polpa de açaí de 1 kg, em caixa.',
            'acai-bia' => 'Meu pacote de polpa tem 1 kg. A retirada é na sexta.',
            'pera-rita' => 'Separei as peras mais maduras para sábado.', 'pera-ana' => 'Posso separar as mais firmes para você.',
            'pera-joao' => 'As peras chegam no sábado.', 'ovos-joao' => 'Cartela com 12 ovos caipiras.',
            'ovos-lia' => 'Ovos caipiras, 12 unidades.', 'ovos-ines' => 'Separei uma dúzia por cartela.',
        ]["$tipo-$slug"];
        inserirDemo('agb_publicacao', 'oferta_id,revisao,liberada,retirada_utc,minimo,recado',
            [$o, 1, 1, $sabado ? '@sabado' : '@sexta', 1, $recado]);
    }
}
echo "COMMIT;\nSELECT @e04_base_vazia AS demonstracao_inserida;\n";
