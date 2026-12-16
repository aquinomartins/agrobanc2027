<?php
declare(strict_types=1);

use Agrobanc\Acesso\Autorizacao;
use Agrobanc\Aplicacao\Executar;
use Agrobanc\Dominio\Medidas;
use Agrobanc\Homologacao\Diagnostico;
use Agrobanc\Http\Falha;
use Agrobanc\Nucleo\{Avaliador, Contexto, Decisao, Estoque, Pedidos, Tipo};
use Agrobanc\Persistencia\Conexao;

require_once __DIR__ . '/../privado/iniciar.php';

function conferir(bool $condicao, string $prova): void
{
    if (!$condicao) {
        throw new RuntimeException('Falha em ' . $prova);
    }
}

function recusar(callable $operacao, string $classe): void
{
    try {
        $operacao();
    } catch (Throwable $erro) {
        if ($erro instanceof $classe) {
            return;
        }
        throw $erro;
    }
    throw new RuntimeException("Faltou recusar com $classe");
}

conferir((new Medidas(123456, 12, 'un'))->reais() === 'R$ 1.234,56', 'centavos');
conferir((new Medidas(PHP_INT_MAX, 1, 'g'))->reais() === 'R$ 92.233.720.368.547.758,07', '64 bits');
conferir(Medidas::local(new DateTimeImmutable('2027-01-01T02:59:59Z')) === '31/12/2026 23:59:59', 'virada local');
recusar(fn() => new Medidas(0, 1, 'g'), InvalidArgumentException::class);
recusar(fn() => new Medidas(1, -1, 'g'), InvalidArgumentException::class);
recusar(fn() => new Medidas(1, 1, 'kg'), InvalidArgumentException::class);
recusar(fn() => new Medidas(1.1, 1, 'ml'), TypeError::class);
conferir(Conexao::produto('8.4.1', 'MySQL Community Server') === 'MySQL', 'Oracle');
conferir(Conexao::produto('8.4.1-MariaDB', 'MySQL') === 'MariaDB', 'MariaDB');
conferir(Conexao::produto('8.4.1', 'outro') !== 'MySQL', 'servidor desconhecido');
$community = 'MySQL Community Server - GPL';
foreach ([
    ['8.4.13-0ubuntu0.26.04.1', '(Ubuntu)', true],
    ['8.4.1', $community, true],
    ['8.0.37', $community, true],
    ['8.0.36', $community, false],
    ['8.0.38', $community, false],
    ['8.0.370', $community, false],
    ['8.0.37-MariaDB', $community, false],
    ['8.0.37', 'MariaDB', false],
    ['8.0.37', 'outra edição', false],
    ['8.4.1', 'MariaDB', false],
    ['8.4.1', 'outro', false],
    ['8.40.1', $community, false],
    ['8.4.inválida', $community, false],
] as [$numero, $edicaoTeste, $esperado]) {
    $item = Diagnostico::verificarBanco($numero, $edicaoTeste);
    conferir($item['ok'] === $esperado, "regra do banco $numero ($edicaoTeste)");
}
$tipos = array_column(Tipo::cases(), 'value');
conferir($tipos === array_map(fn(int $n) => sprintf('D%02d', $n), range(1, 14)), 'D01 a D14');
if (is_file(__DIR__ . '/../plano/escopo.json')) {
    $escopo = json_decode(file_get_contents(__DIR__ . '/../plano/escopo.json'), true, 512, JSON_THROW_ON_ERROR);
    conferir($tipos === array_column($escopo['decisoes'], 'id'), 'tipos do caderno');
}

$acesso = new Autorizacao('a', ['lote:1' => ['Ajustar saldo'], 'intencao:2' => ['Confirmar pedido']]);
recusar(fn() => $acesso->exigir('a', 'Ajustar saldo', 'lote:2'), Falha::class);
recusar(fn() => $acesso->exigir('b', 'Ajustar saldo', 'lote:1'), Falha::class);
recusar(fn() => $acesso->exigir('a', 'Atribuir privilégios', 'lote:1'), Falha::class);
$duplo = new class implements Avaliador, Estoque, Pedidos {
    public array $efeitos = [];
    public string $modo = 'ok';
    public int $avaliacoes = 0;

    public function avaliar(Contexto $contexto, array $fatos): Decisao
    {
        $this->avaliacoes++;
        return new Decisao($this->modo === 'divergente' ? clone $contexto : $contexto,
            'id', 'teste', $this->modo !== 'negado', 'controle',
            new DateTimeImmutable($this->modo === 'expirado' ? '-1 minute' : '+1 minute'));
    }
    public function movimentar(Decisao $d): void { $this->efeitos[] = 'estoque'; }
    public function gravarAcordo(Decisao $d): void { $this->efeitos[] = 'pedidos'; }
};
$executar = new Executar($duplo, $duplo, $duplo);
$ctx = fn(Tipo $tipo, string $acao, string $recurso, bool $sim = false) =>
    new Contexto($tipo, 'a', $acao, $recurso, 1, 'teste', new DateTimeImmutable(), hash('sha256', '[]'), $sim);
$ajuste = $ctx(Tipo::Catalogo, 'Ajustar saldo', 'lote:1');
recusar(fn() => $executar->aplicar($acesso, $ctx(Tipo::Politica, 'Publicar', 'lote:1'), []), Falha::class);
recusar(fn() => $executar->aplicar($acesso, $ctx(Tipo::Catalogo, 'Ajustar saldo', 'lote:1', true), []), DomainException::class);
recusar(fn() => $executar->aplicar($acesso, $ajuste, [1]), DomainException::class);
conferir($duplo->avaliacoes === 0, 'autorizar antes de avaliar');
foreach (['negado', 'divergente', 'expirado'] as $modo) {
    $duplo->modo = $modo;
    recusar(fn() => $executar->aplicar($acesso, $ajuste, []), DomainException::class);
}
$duplo->modo = 'ok';
recusar(fn() => $executar->aplicar($acesso, $ctx(Tipo::Troca, 'Ajustar saldo', 'lote:1'), []), DomainException::class);
$executar->aplicar($acesso, $ajuste, []);
$executar->aplicar($acesso, $ctx(Tipo::Aceite, 'Confirmar pedido', 'intencao:2'), []);
conferir($duplo->efeitos === ['estoque', 'pedidos'], 'isolamento dos efeitos');
echo "OK · F09 F11 S05 · medidas, tempo, produto, permissões e despacho com duplos de teste.\n";
require __DIR__ . '/nucleo.php';

require __DIR__ . '/decisoes-e05.php';

require __DIR__ . '/decisoes-e073.php';
