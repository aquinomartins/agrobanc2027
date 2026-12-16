<?php
declare(strict_types=1);

use Agrobanc\Nucleo\Motor;

function passoRetirada(array &$cliente, array $pedido, string $operacao, ?string $banca = null, int $status = 200, array $extras = []): array
{
    return contaHttp($cliente,'pedidoTransicao',$extras + [
        'id'=>$pedido['intencao'],'operacao'=>$operacao,'versao'=>$pedido['versao'],'chave'=>bin2hex(random_bytes(16)),
    ] + ($banca ? ['banca'=>$banca] : []),$status);
}

// Completa um pedido no mesmo laboratório em que o navegador eleva o auditor.
$loginBancaAuditada = ['email'=>'banca-retirada@example.invalid','senha'=>bin2hex(random_bytes(18))];
$bancaAuditada = $pedidoAuditoria['termos']['banca'];
$atendenteAuditado = entrarAtendimento($loginBancaAuditada,'Atendente de ensaio');
$pdo->prepare("INSERT INTO agb_membro (conta,banca,papel) SELECT id,UNHEX(?),'atendente' FROM agb_conta WHERE email=?")
    ->execute([$bancaAuditada,$loginBancaAuditada['email']]);
contaHttp($atendenteAuditado,'perfil',['espaco'=>'vendedor','banca'=>$bancaAuditada]);
$andamento = $pedidoAuditoria;
foreach (['preparar','pronto','saida'] as $acao) {
    $andamento = passoRetirada($atendenteAuditado,$andamento,$acao,$bancaAuditada);
}
$andamento = passoRetirada($compradoraAuditoria,$andamento,'receber');
conferir($andamento['fase'] === 'entregue' && $andamento['recebido'] && $andamento['pagamento'] === 'pendente',
    'recebimento isolado ainda pendente de pagamento');
$andamento = passoRetirada($atendenteAuditado,$andamento,'pagamento',$bancaAuditada);
conferir($andamento['fase'] === 'concluido' && $andamento['versao'] === 6, 'compra concluída com ambas as evidências');
$dataIndicadorE073 = (new DateTimeImmutable('now',new DateTimeZone('America/Sao_Paulo')))->format('Y-m-d');
contaHttp($atendenteAuditado,'pedidoIndicadores',['inicio'=>$dataIndicadorE073,'fim'=>$dataIndicadorE073],403);

configEnsaio('Contas',$cfgDemoConta);
configEnsaio('Feira',$cfgDemoFeira);
$pdo->exec('USE ensaio_ficticio');
try {
    // Reutiliza o único pedido confirmado em T14 e as duas sessões que disputaram o pacote.
    $loteE073 = $pedidoE072['termos']['lote'];
    $saldoE073 = $pdo->prepare('SELECT saldo,comprometido FROM agb_estoque WHERE lote=UNHEX(?)');
    $lerSaldo = static function () use ($saldoE073,$loteE073): array {
        $saldoE073->execute([$loteE073]);
        return $saldoE073->fetch(PDO::FETCH_NUM);
    };
    $ajustar->execute([1,$loteE073]);
    conferir($lerSaldo() === [1,1],'X13 compromisso aberto antes da saída');
    passoRetirada($vencedora,$pedidoE072,'saida',null,403);
    passoRetirada($atendenteAna,$pedidoE072,'preparar',$anaE07,404);
    passoRetirada($atendenteRita,$pedidoE072,'saida',$ritaE07,409);
    $atual = passoRetirada($atendenteRita,$pedidoE072,'preparar',$ritaE07);
    passoRetirada($atendenteRita,$pedidoE072,'pronto',$ritaE07,409);
    $atual = passoRetirada($atendenteRita,$atual,'pronto',$ritaE07);
    conferir($lerSaldo() === [1,1],'marcar pronto não baixa o lote');
    $atual = passoRetirada($atendenteRita,$atual,'pagamento',$ritaE07);
    conferir($atual['pagamento'] === 'declarado' && $atual['fase'] === 'pronto' && !$atual['recebido'],
        'T17 pagamento declarado sem recebimento');
    passoRetirada($vencedora,$atual,'receber',null,409);
    passoRetirada($vencedora,$atual,'cancelar',null,409);

    $chaveSaida = ['chave'=>bin2hex(random_bytes(16))];
    $pdo->exec("CREATE TRIGGER falha_saida BEFORE INSERT ON agb_evento_pedido FOR EACH ROW
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='retirada teste'");
    try {
        passoRetirada($atendenteRita,$atual,'saida',$ritaE07,503,$chaveSaida);
        conferir($lerSaldo() === [1,1] && $pdo->query("SELECT COUNT(*) FROM agb_movimento WHERE tipo='saida_pedido'")->fetchColumn() === 0,
            'falha intermediária reverte baixa, compromisso e movimento');
    } finally {
        $pdo->exec('DROP TRIGGER falha_saida');
    }
    $baixado = passoRetirada($atendenteRita,$atual,'saida',$ritaE07,200,$chaveSaida);
    conferir($baixado['fase'] === 'entregue' && !$baixado['recebido'] && $lerSaldo() === [0,0],'X13 única baixa física');
    conferir($baixado === passoRetirada($atendenteRita,$atual,'saida',$ritaE07,200,$chaveSaida),'reenvio da mesma saída');
    conferir($baixado === passoRetirada($atendenteRita,$baixado,'saida',$ritaE07),'repetição de saída com outra chave');
    passoRetirada($atendenteRita,$baixado,'pagamento',$ritaE07,409,$chaveSaida);
    $fim = passoRetirada($vencedora,$baixado,'receber');
    conferir($fim['fase'] === 'concluido' && $fim['recebido'] && !$fim['acoes'],'T17 conclusão com compra recebida');
    passoRetirada($vencedora,$fim,'cancelar',null,409);
    $baixa = $pdo->query("SELECT quantidade FROM agb_movimento WHERE tipo='saida_pedido'")->fetchAll(PDO::FETCH_COLUMN);
    conferir($baixa === [1] && $lerSaldo() === [0,0],'sem segunda movimentação');
    $evento = $pdo->query("SELECT LOWER(HEX(decisao)) AS id,memoria,HEX(movimento) AS movimento
        FROM agb_transicao_pedido WHERE operacao='saida'")->fetch(PDO::FETCH_ASSOC);
    conferir($evento['movimento'] !== null && Motor::reproduzir($evento['memoria'],$evento['id'])->valores['efeitoEstoque'] === 'baixado',
        'D10 replay e vínculo com movimento');

    $ajustar->execute([20,$loteE073]);
    $cancelar = confirmarE072($contaA,revisarE072($contaA,$ofertaE07));
    $emPreparo = passoRetirada($atendenteRita,$cancelar,'preparar',$ritaE07);
    $chaveCancelamento = ['chave'=>bin2hex(random_bytes(16))];
    $cancelado = passoRetirada($contaA,$emPreparo,'cancelar',null,200,$chaveCancelamento);
    conferir($cancelado['fase'] === 'cancelado' && $lerSaldo() === [20,0]
        && $cancelado === passoRetirada($contaA,$emPreparo,'cancelar',null,200,$chaveCancelamento), 'T16 única liberação do compromisso');
    passoRetirada($atendenteRita,$cancelado,'saida',$ritaE07,409);
    conferir($pdo->query("SELECT COUNT(*) FROM agb_evento_pedido WHERE tipo='pedido_cumprido' AND processado IS NULL")->fetchColumn() === 1,
        'um único evento pendente de cumprimento');
    echo "OK · E07.3 HTTPS · T14 a T17, preparo, pagamento, recebimento, baixa única, cancelamento, rollback e D10 reproduzível.\n";
} finally {
    configEnsaio('Contas',$cfgConta);
    configEnsaio('Feira',$leitura);
    $pdo->exec('USE ensaio');
}
