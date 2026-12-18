<?php
declare(strict_types=1);

use Agrobanc\Acesso\Autorizacao;
use Agrobanc\Aplicacao\RegistrarCalculo;
use Agrobanc\Feira\Catalogo;
use Agrobanc\Nucleo\{Motor, Politica, Tipo};
use Agrobanc\Http\Falha;

require_once __DIR__ . '/../privado/Feira/Catalogo.php';
require_once __DIR__ . '/../privado/Aplicacao/RegistrarCalculo.php';

foreach (['raiz-www' => 'publico/feira', 'agrobanc_privado' => 'publico-privado'] as $nome => $pasta) {
    $zip = new ZipArchive();
    conferir($zip->open("entrega/www/$nome.zip") === true && $zip->extractTo("$lab/$pasta"), 'extrair feira');
    $zip->close();
}
file_put_contents("$lab/publico/feira/ligacao.php", "<?php return dirname(__DIR__, 2) . '/publico-privado';");
copy('entrega/www/003_publicacao.sql', "$lab/banco/003.sql");
importar('003');
foreach (['004_contas', '005_catalogo', '006_comparacoes', '007_feira', '008_atendimento', '009_pedidos', '010_retiradas', '011_suporte', '012_avisos', '013_feira_direta', '014_resultados_operacao', '015_versoes_mecanismos'] as $nome) {
    $versaoArquivo = substr($nome, 0, 3);
    copy("entrega/www/$nome.sql", "$lab/banco/$versaoArquivo.sql");
    importar($versaoArquivo);
}
$leitura = ['dominio' => $host, 'servidor' => 'localhost', 'porta' => 3306,
    'banco' => 'ensaio', 'usuario' => 'feira', 'senha' => bin2hex(random_bytes(32))];
$pdo->exec('CREATE USER feira@localhost IDENTIFIED BY ' . $pdo->quote($leitura['senha']));
foreach (['agb_publicacao', 'agb_oferta_revisao', 'agb_oferta', 'agb_lote', 'agb_produto', 'agb_banca', 'agb_regiao', 'agb_banca_perfil', 'agb_oferta_termos', 'agb_estoque', 'agb_imagem', 'agb_venda_direta', 'agb_ocorrencia_estoque', 'agb_categoria','agb_produto_referencia','agb_classificacao_banca'] as $tabela) {
    $pdo->exec("GRANT SELECT ON ensaio.$tabela TO feira@localhost");
}
$pdo->exec("GRANT SELECT, INSERT, UPDATE ON ensaio.agb_descoberta TO feira@localhost");
$pdo->exec('GRANT SELECT, INSERT, UPDATE(zero,uma,varias,sem_estoque) ON ensaio.agb_busca_abastecimento TO feira@localhost');
$pdo->exec("GRANT SELECT, INSERT ON ensaio.agb_troca TO feira@localhost");
foreach (['agb_comparacao', 'agb_exposicao'] as $tabela) {
    $pdo->exec("GRANT SELECT, INSERT ON ensaio.$tabela TO feira@localhost");
}
$leitor = new PDO("$dsn;dbname=ensaio", 'feira', $leitura['senha']);
recusar(fn() => $leitor->exec('UPDATE agb_publicacao SET liberada=1'), PDOException::class);
recusar(fn() => $leitor->query('SELECT * FROM agb_registro_calculo'), PDOException::class);
recusar(fn() => $leitor->exec("UPDATE agb_comparacao SET motivos='{}'"), PDOException::class);
function paginaFeira(string $consulta, int $esperado = 200): string
{
    global $origem, $lab;
    $ctx = stream_context_create(['ssl' => ['cafile' => "$lab/ca.crt"], 'http' => ['ignore_errors' => true]]);
    $html = file_get_contents("$origem/feira/index.php$consulta", false, $ctx);
    $cabecalhos = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : $http_response_header;
    conferir(str_contains($cabecalhos[0], " $esperado "), 'HTTP da feira ' . $cabecalhos[0]);
    return $html;
}
paginaFeira('', 503);
file_put_contents("$lab/publico-privado/Feira/config.php", '<?php return ' . var_export($leitura, true) . ';');
conferir(str_contains(paginaFeira(''), 'Ainda não há'), 'sem publicação automática');
$pdo->exec("SET @nova=UUID_TO_BIN(UUID()), @lote=UUID_TO_BIN(UUID())");
$pdo->exec("INSERT INTO agb_lote VALUES (@lote, @b2, @p, 1000)");
$pdo->exec("INSERT INTO agb_oferta VALUES (@nova, @b2, @lote)");
$pdo->exec("INSERT INTO agb_oferta_revisao VALUES (@nova, 1, 1800, @inicio, DATE_ADD(@inicio, INTERVAL 5 DAY))");
$pdo->exec("INSERT INTO agb_publicacao VALUES
    (@o, 1, 1, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 2 DAY), 10, 1, 'Sem açúcar.'),
    (@nova, 1, 1, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 1 DAY), 10, 1, 'Caixa <script>alert(1)</script>')");
$pdo->exec("SET @regional=UUID_TO_BIN(UUID()), @foto1=UUID_TO_BIN(UUID()), @foto2=UUID_TO_BIN(UUID())");
$pdo->exec("INSERT INTO agb_regiao (id,nome) VALUES (@regional,'São Sebastião, DF')");
$pdo->exec("INSERT INTO agb_conta (id,email,nome,senha,ativa) VALUES
    ('" . str_repeat('A', 32) . "','bancaa@example.invalid','Titular fictício 1','!',0),
    ('" . str_repeat('B', 32) . "','bancab@example.invalid','Titular fictício 2','!',0)");
$pdo->exec("INSERT INTO agb_banca_perfil (banca,regiao,retirada,estado,solicitante) VALUES
    (@b1,@regional,'Feira de teste','habilitada','" . str_repeat('A', 32) . "'),
    (@b2,@regional,'Feira de teste','habilitada','" . str_repeat('B', 32) . "')");
$pdo->exec('INSERT INTO agb_estoque (lote,saldo) VALUES (@l,10),(@lote,10)');
$imagemLegada = file_get_contents(__DIR__ . '/recursos/acai.webp');
$dimensoes = getimagesizefromstring($imagemLegada);
$salvar = $pdo->prepare('INSERT INTO agb_imagem (id,banca,bytes,largura,altura)
    VALUES (@foto1,@b1,?,?,?),(@foto2,@b2,?,?,?)');
$salvar->execute([$imagemLegada, $dimensoes[0], $dimensoes[1], $imagemLegada, $dimensoes[0], $dimensoes[1]]);
$pdo->exec("INSERT INTO agb_oferta_termos VALUES
    (@o,1,@b1,'Açaí','Pacote','sem','Feira de teste',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 2 DAY),'retirada',@foto1,NULL),
    (@nova,1,@b2,'Açaí','Caixa','com','Feira de teste',DATE_ADD(UTC_TIMESTAMP(),INTERVAL 1 DAY),'retirada',@foto2,NULL)");
$html = paginaFeira('?q=acai&ordem=preco');
conferir(str_contains($html, 'R$ 5 a menos por kg') && str_contains($html, '21,7%')
    && str_contains($html, '&lt;script&gt;') && !str_contains($html, '<script>alert'), 'comparação e escape');
paginaFeira('?ordem=invalida', 400);
conferir(str_contains(paginaFeira('?q=ausente'), 'Nenhuma oferta'), 'busca sem resultado');
$pdo->exec('UPDATE agb_estoque SET saldo=0 WHERE lote=@lote');
conferir(str_contains(paginaFeira(''), 'Uma banca'), 'saldo esgotado');
$pdo->exec('UPDATE agb_estoque SET saldo=10 WHERE lote=@lote');
$oferta = $pdo->query('SELECT HEX(@o)')->fetchColumn();
$pdo->beginTransaction();
$fatos = Catalogo::fatos((new Catalogo($pdo))->bloquear($oferta));
$pdo->rollBack();
$motor = new Motor([new Politica($oferta, 0, 253402300799, 500, 0)]);
$acao = new RegistrarCalculo($pdo, $motor);
$aut = new Autorizacao('conta', [$oferta => ['Registrar cálculo']]);
$decidir = fn($tipo = Tipo::Preco, $sim = false, $tempo = 'now') =>
    $motor->pedir($tipo, 'conta', $oferta, 1, new DateTimeImmutable($tempo), $fatos, $sim);
$d = $decidir();
$intencao = bin2hex(random_bytes(16));
$aplicar = fn($decisao, $demanda = 1, $ator = 'conta') =>
    $acao->aplicar($aut, $ator, $intencao, $oferta, $demanda, $decisao);
recusar(fn() => $aplicar($d, 1, 'outro'), Falha::class);
recusar(fn() => $aplicar($decidir(Tipo::Aceite)), DomainException::class);
recusar(fn() => $aplicar($decidir(Tipo::Preco, true)), DomainException::class);
recusar(fn() => $aplicar($decidir(Tipo::Preco, false, '-10 minutes')), DomainException::class);
recusar(fn() => $aplicar($d, 2), DomainException::class);
demonstrar();
conferir($pdo->query('SELECT COUNT(*) FROM agb_registro_calculo')->fetchColumn() === 0, 'sem gravação');
conferir($aplicar($d) === $aplicar($d), 'repetição idempotente');
conferir($pdo->query('SELECT COUNT(*) FROM agb_registro_calculo')->fetchColumn() === 1, 'um único efeito');
$pdo->exec('UPDATE agb_publicacao SET liberada=0 WHERE oferta_id=@o');
recusar(fn() => $aplicar($d), DomainException::class);
$pdo->exec('INSERT INTO agb_oferta_revisao SELECT oferta_id, 2, 2400, inicio_utc, fim_utc FROM agb_oferta_revisao WHERE oferta_id=@o');
$pdo->exec('INSERT INTO agb_oferta_termos SELECT oferta, 2, banca, variedade, embalagem, acucar, ponto, ate,
    modalidade, capa, foto FROM agb_oferta_termos WHERE oferta=@o AND revisao=1');
$pdo->exec('UPDATE agb_publicacao SET liberada=1, revisao=2 WHERE oferta_id=@o');
recusar(fn() => $aplicar($d), DomainException::class);
conferir(str_contains(paginaFeira(''), 'R$ 6 a menos por kg'), 'revisão atualizada');
$historico = $pdo->query('SELECT memoria FROM agb_registro_calculo')->fetchColumn();
conferir(Motor::reproduzir($historico, $d->id)->valores['unitario'] === 2300, 'reproduzir do banco');
echo "OK · Feira HTTPS, leitura restrita, comparação e gravação vinculada com revisão e repetição.\n";
$pdo->exec("UPDATE agb_publicacao SET recado='Polpa em caixa de 1 kg.' WHERE oferta_id=@nova");
foreach (['tela', 'rotina', 'suporte'] as $via) {
    $contexto = new Agrobanc\Nucleo\Contexto(Tipo::Preco, 'conta', $via, $oferta, 1, $d->contexto->politica,
        $d->contexto->instante, $d->contexto->hashFatos);
    $invalida = $motor->avaliar($contexto, $fatos);
    conferir(!$invalida->permitida, 'sem atalho de autorização');
    recusar(fn() => $aplicar($invalida), DomainException::class);
}
conferir($pdo->query('SELECT COUNT(*) FROM agb_registro_calculo')->fetchColumn() === 1, 'vias alternativas sem efeito');
