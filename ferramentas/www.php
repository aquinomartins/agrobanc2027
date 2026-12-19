<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}
chdir(dirname(__DIR__));
$destino = 'entrega/www';
if (!is_dir($destino) && !mkdir($destino, 0750, true)) {
    throw new RuntimeException('Sem pasta de entrega.');
}
$grupos = [
    'publico/www' => ['index.php', 'interface.php', 'rede.js', 'feira.css', 'feira-fundo.webp', 'feira.js', 'pessoal.js', 'ligacao.php', 'conta.php', 'conta.css', 'conta.js', 'acesso.php',
        'bancas.js', 'bancas.css', 'foto.php', 'loja.php', 'feira.php', 'atendimento.php', 'atendimento.js', 'atendimento.css', 'termos.js', 'pedido.php', 'pedido.js', 'pedido.css', 'retorno.js', 'suporte.php', 'suporte.js', 'avisos.php', 'avisos.js', 'publicar.php', 'publicar.js', 'mecanismos.php', 'mecanismos.js'],
    'privado' => ['Feira/Catalogo.php', 'Feira/config.exemplo.php', 'Persistencia/Conexao.php',
        'Nucleo/carregar.php', 'Nucleo/Contratos.php', 'Nucleo/Motor.php', 'Nucleo/Precos.php', 'Nucleo/Resultado.php',
        'Nucleo/Acesso.php', 'Nucleo/Aceite.php', 'Nucleo/Conciliacao.php', 'Nucleo/ExcecaoPedido.php', 'Nucleo/GestaoPolitica.php', 'Nucleo/Catalogo.php', 'Nucleo/Elegibilidade.php',
        'Feira/Filtros.php', 'Feira/Entrada.php', 'Feira/Comparacoes.php', 'Feira/Descoberta.php', 'Feira/Vista.php', 'Http/Falha.php', 'Feira/iniciar.php', 'Feira/formatar.php',
        'Catalogo/Imagem.php', 'Catalogo/Publicacao.php', 'Catalogo/Modulo.php', 'Catalogo/Ofertas.php',
        'Contas/Chaves.php', 'Contas/Colecao.php',
        'Contas/Identidade.php', 'Contas/Dispositivo.php',
        'Contas/Permissoes.php',
        'Contas/Servico.php', 'Atendimento/Modulo.php', 'Atendimento/Cotacao.php', 'Pedidos/Modulo.php', 'Pedidos/Retirada.php', 'Pedidos/Indicadores.php', 'Suporte/Modulo.php', 'Suporte/Ocorrencias.php',
        'Avisos/Modulo.php', 'Avisos/ResultadosOperacao.php', 'Avisos/Processador.php', 'Avisos/executar.php', 'Mecanismos/Modulo.php', 'Mecanismos/Ensaio.php',
        'Contas/WebAuthn/Attestation/AttestationObject.php',
        'Contas/WebAuthn/Attestation/AuthenticatorData.php',
        'Contas/WebAuthn/Attestation/Format/FormatBase.php',
        'Contas/WebAuthn/Attestation/Format/None.php',
        'Contas/WebAuthn/Binary/ByteBuffer.php',
        'Contas/WebAuthn/CBOR/CborDecoder.php',
        'Contas/WebAuthn/LICENSE',
        'Contas/WebAuthn/WebAuthn.php',
        'Contas/WebAuthn/WebAuthnException.php',
        'Contas/config.exemplo.php',
    ],
];
foreach (['usuario', 'senha', 'banco', 'segredo', 'remetente'] as $campo) {
    if ((require 'privado/Contas/config.exemplo.php')[$campo] !== '') {
        throw new RuntimeException('Modelo de identidade preenchido.');
    }
}
$manifesto = '';
foreach ($grupos as $raiz => $lista) {
    $nome = $raiz === 'privado' ? 'agrobanc_privado.zip' : 'raiz-www.zip';
    $zip = new ZipArchive();
    if ($zip->open("$destino/$nome", ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
        throw new RuntimeException('Falha ao abrir pacote.');
    }
    foreach ($lista as $arquivo) {
        $caminho = "$raiz/$arquivo";
        if (realpath($caminho) !== getcwd() . "/$caminho" || !$zip->addFile($caminho, $arquivo)) {
            throw new RuntimeException("Origem inválida em $arquivo");
        }
        $zip->setMtimeName($arquivo, 1609459200);
    }
    if (!$zip->close() || $zip->open("$destino/$nome", ZipArchive::CHECKCONS) !== true || $zip->numFiles !== count($lista)) {
        throw new RuntimeException("Pacote inválido em $nome");
    }
    foreach ($lista as $arquivo) {
        if ($zip->getFromName($arquivo) !== file_get_contents("$raiz/$arquivo")) {
            throw new RuntimeException('Arquivos divergentes.');
        }
    }
    $zip->close();
    $manifesto .= hash_file('sha256', "$destino/$nome") . "  $nome\n";
}
foreach (['001_fundacao', '002_revisoes', '003_publicacao', '004_contas', '005_catalogo', '006_comparacoes', '007_feira', '008_atendimento', '009_pedidos', '010_retiradas', '011_suporte', '012_avisos', '013_feira_direta', '014_resultados_operacao', '015_versoes_mecanismos', '016_gestao_ofertas'] as $nome) {
    $arquivo = "banco/migracoes/$nome.sql";
    [$corpo, $registro] = explode("-- REGISTRO\n", file_get_contents($arquivo));
    if (!str_contains($registro, hash('sha256', $corpo)) || !copy($arquivo, "$destino/$nome.sql")) {
        throw new RuntimeException('Migração divergente.');
    }
    $manifesto .= hash_file('sha256', $arquivo) . "  $nome.sql\n";
}
foreach (['usuario', 'senha', 'banco'] as $campo) {
    if ((require 'privado/Feira/config.exemplo.php')[$campo] !== '') {
        throw new RuntimeException('O modelo de configuração deve estar vazio.');
    }
}
file_put_contents("$destino/SHA256.txt", $manifesto);
echo "OK · Pacotes da feira e migrações conferidos.\n";
