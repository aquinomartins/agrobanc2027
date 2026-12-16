<?php
declare(strict_types=1);

use Agrobanc\Nucleo\Motor;

function postoSuporte(PDO $pdo, string $lab, string $email, string $papel = 'suporte'): array
{
    $cliente = entrarAtendimento(['email'=>$email,'senha'=>bin2hex(random_bytes(16))],'Suporte de ensaio');
    $q = $pdo->prepare('SELECT id FROM agb_conta WHERE email=?');
    $q->execute([$email]);
    $id = $q->fetchColumn();
    $chave = bin2hex(random_bytes(16));
    $versao = strtoupper(bin2hex(random_bytes(16)));
    $pdo->prepare("INSERT INTO agb_chave (id,conta,credencial,publica,contador,sincronizavel,nome)
        VALUES (?,?,?,'fixture',0,0,'Laboratório')")->execute([$chave,$id,random_bytes(32)]);
    $pdo->prepare("INSERT INTO agb_operador (conta,chave,papel,valido_ate,versao)
        VALUES (?,?,?,UTC_TIMESTAMP()+INTERVAL 15 MINUTE,UNHEX(?))")->execute([$id,$chave,$papel,$versao]);
    $arquivo = "$lab/sess_" . explode('=',$cliente['cookie'])[1];
    $sessaoOriginal = file_get_contents($arquivo);
    conferir(str_contains($sessaoOriginal,'espaco|s:9:"comprador";'),'suporte parte de conta autenticada');
    file_put_contents($arquivo,str_replace('espaco|s:9:"comprador";','espaco|s:13:"administracao";',$sessaoOriginal)
        . 'admin|' . serialize(['chave'=>$chave,'papel'=>$papel,'versao'=>$versao,'ate'=>time()+600]));
    return $cliente;
}

function abrirE081(array &$sessao, array $pedido, string $tipo, array $dados = []): array
{
    return contaHttp($sessao,'casoAbrir',$dados + ['pedido'=>$pedido['pedido'],'tipo'=>$tipo,
        'chave'=>bin2hex(random_bytes(16)),'texto'=>'Conferir situação da retirada.']);
}
function atuarE081(array &$sessao, array $caso, string $operacao, array $dados = [], int $status = 200): array
{
    return contaHttp($sessao,'casoRegistrar',$dados + $caso + ['operacao'=>$operacao,
        'chave'=>bin2hex(random_bytes(16)),'texto'=>'Registro do ensaio.'],$status);
}

$casoNavegador = abrirE081($compradoraAuditoria,$pedidoAuditoria,'retirada');
configEnsaio('Contas',$cfgDemoConta);
configEnsaio('Feira',$cfgDemoFeira);
$pdo->exec('USE ensaio_ficticio');
try {
    $op = postoSuporte($pdo,$lab,'suporte-a@example.invalid');
    $outraOp = postoSuporte($pdo,$lab,'suporte-b@example.invalid');
    $gestao = ['gestao'=>true];
    $caixaRita = ['banca'=>$ritaE07];
    $base = ['pedido'=>$fim['pedido'],'tipo'=>'pagamento','chave'=>bin2hex(random_bytes(16)),'texto'=>'Solicito conferir o pagamento.'];
    contaHttp($atendenteAna,'casoAbrir',$base+['banca'=>$anaE07],404);
    contaHttp($vencedora,'casoAbrir',$base,403,['csrf'=>'incorreto']);
    $protocolo = contaHttp($vencedora,'casoAbrir',$base);
    conferir(contaHttp($vencedora,'casoAbrir',$base) === $protocolo,'protocolo idempotente');
    contaHttp($vencedora,'casoAbrir',['texto'=>'Outro conteúdo']+$base,409);
    contaHttp($vencedora,'casoAbrir',['chave'=>bin2hex(random_bytes(16))]+$base,409);
    contaHttp($atendenteAna,'casoConsultar',$protocolo+['banca'=>$anaE07],404);
    contaHttp($vencedora,'casoConsultar',$protocolo+$gestao,403);
    conferir(!contaHttp($op,'casoConsultar',$protocolo+$gestao)['historico'],'fila sem conteúdo até atribuição');
    atuarE081($op,$protocolo,'assumir',$gestao);
    $atribuido = contaHttp($op,'casoConsultar',$protocolo+$gestao);
    conferir($atribuido['status'] === 'em_atendimento' && count($atribuido['historico']) === 2 && $atribuido['prazo'],'responsável e prazo');
    atuarE081($outraOp,$protocolo,'comentar',$gestao,403);
    conferir(!contaHttp($outraOp,'casoConsultar',$protocolo+$gestao)['historico'],'sigilo também entre atendentes');
    contaHttp($op,'mensagens',$canalE07,404);
    $estorno = $gestao + ['desfecho'=>'estornado','chave'=>bin2hex(random_bytes(16))];
    atuarE081($op,$protocolo,'resolver',$estorno,409);
    $estorno['estornoConferido'] = true;
    $saldoAnterior = $lerSaldo();
    $fechado = atuarE081($op,$protocolo,'resolver',$estorno);
    conferir($fechado['pedidoEstado']['pagamento'] === 'estorno_integral' && $lerSaldo() === $saldoAnterior
        && atuarE081($op,$protocolo,'resolver',$estorno) === $fechado, 'estorno pós-saída sem nova baixa');
    $sql = $pdo->query("SELECT memoria,LOWER(HEX(decisao)) AS id FROM agb_caso_evento WHERE acao='resolver'")->fetch(PDO::FETCH_ASSOC);
    conferir(Motor::reproduzir($sql['memoria'],$sql['id'])->valores['desfecho'] === 'estornado'
        && !str_contains($sql['memoria'],'Registro do ensaio'), 'D12 reproduzível sem a observação');
    $devolvido = abrirE081($vencedora,$fim,'devolucao');
    atuarE081($atendenteRita,$devolvido,'devolver',$caixaRita+['quantidade'=>2],409);
    atuarE081($atendenteRita,$devolvido,'devolver',$caixaRita+['quantidade'=>1]);
    atuarE081($op,$devolvido,'assumir',$gestao);
    atuarE081($op,$devolvido,'resolver',$gestao+['desfecho'=>'devolucao_avaliada']);
    conferir($pdo->query('SELECT pacotes FROM agb_devolucao_quarentena')->fetchColumn() === 1
        && $lerSaldo() === $saldoAnterior,'devolução avaliada em quarentena sem reintegração automática');

    $pdo->prepare("UPDATE agb_membro SET papel='titular' WHERE banca=UNHEX(?) AND conta=(SELECT id FROM agb_conta WHERE email=?)")
        ->execute([$ritaE07,$loginRita['email']]);
    $compra = confirmarE072($contaA,revisarE072($contaA,$ofertaE07));
    $revisaoPendente = revisarE072($contaB,$ofertaE07);
    $pronto = passoRetirada($atendenteRita,passoRetirada($atendenteRita,$compra,'preparar',$ritaE07),'pronto',$ritaE07);
    $contagem = $caixaRita+['lote'=>$loteE073,'saldoAtual'=>20,'contado'=>0,'chaveEnvio'=>bin2hex(random_bytes(16))];
    $falta = contaHttp($atendenteRita,'loteConferir',$contagem);
    conferir($falta['bloqueado'] && count($falta['casos']) === 1 && $falta == contaHttp($atendenteRita,'loteConferir',$contagem),
        'contagem física abaixo do compromisso abre uma ocorrência com reenvio idempotente');
    confirmarE072($contaB,$revisaoPendente,409);
    passoRetirada($atendenteRita,$pronto,'saida',$ritaE07,409);
    $busca = apiFeira($navegacao,'?q=acai')['dados']['pares'];
    conferir(!array_intersect([$ofertaE07,$irmaE072],array_merge(...array_map(fn($p)=>array_column($p['itens'],'id'),$busca))),
        'ocorrência suspende os anúncios irmãos');
    $casoFalta = ['id'=>$falta['casos'][0]];
    atuarE081($op,$casoFalta,'assumir',$gestao);
    atuarE081($op,$casoFalta,'resolver',$gestao+['desfecho'=>'cancelado']);
    conferir($lerSaldo() === [20,0],'cancelamento mediado libera o compromisso');
    $conferido = contaHttp($atendenteRita,'loteConferir',['chaveEnvio'=>bin2hex(random_bytes(16))]+$contagem);
    conferir(!$conferido['bloqueado'] && $lerSaldo() === [0,0],'nova contagem registra perda física após liberar compromissos');
    $ajustar->execute([20,$loteE073]);

    $pago = confirmarE072($contaA,revisarE072($contaA,$ofertaE07));
    foreach (['preparar','pronto','pagamento'] as $acao) {
        $pago = passoRetirada($atendenteRita,$pago,$acao,$ritaE07);
    }
    $semRetirada = abrirE081($contaA,$pago,'cancelamento');
    atuarE081($op,$semRetirada,'assumir',$gestao);
    atuarE081($op,$semRetirada,'resolver',$gestao+['desfecho'=>'cancelado'],409);
    conferir($lerSaldo() === [20,1],'pagamento antes da retirada exige conciliação');
    $reembolso = atuarE081($op,$semRetirada,'resolver',$gestao+['desfecho'=>'estornado','estornoConferido'=>true]);
    conferir($reembolso['pedidoEstado']['fase'] === 'cancelado' && $reembolso['pedidoEstado']['pagamento'] === 'estorno_integral'
        && $lerSaldo() === [20,0], 'estorno antes da saída libera o compromisso uma vez');
    $auditoriaE081 = postoSuporte($pdo,$lab,'auditoria-e081@example.invalid','auditoria');
    $indicador = contaHttp($auditoriaE081,'pedidoIndicadores',['inicio'=>$dataIndicadorE073,'fim'=>$dataIndicadorE073])['resultado'];
    conferir($indicador['estornados'] === 2 && $indicador['cumpridos'] === 0 && $indicador['atendidos'] === 0,
        'estornos reais fora das compras cumpridas mesmo com saída anterior');
    $pdo->prepare("UPDATE agb_membro SET papel='atendente' WHERE banca=UNHEX(?) AND conta=(SELECT id FROM agb_conta WHERE email=?)")
        ->execute([$ritaE07,$loginRita['email']]);
    echo "OK · E08.1 HTTPS · protocolo, atribuição, acesso mínimo, estorno, quarentena, falta física e conciliação de estoque.\n";
} finally {
    configEnsaio('Contas',$cfgConta);
    configEnsaio('Feira',$leitura);
    $pdo->exec('USE ensaio');
}
