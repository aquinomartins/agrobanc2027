<?php
declare(strict_types=1);

function entrarAtendimento(array $credenciais, ?string $nome = null): array
{
    $sessaoAtendimento = [];
    contaHttp($sessaoAtendimento, 'estado');
    if ($nome) {
        contaHttp($sessaoAtendimento, 'cadastro', ['email' => $credenciais['email']]);
        contaHttp($sessaoAtendimento, 'confirmar', ['nome' => $nome, 'senha' => $credenciais['senha'], 'codigo' => codigoCaixa()]);
    } else {
        contaHttp($sessaoAtendimento, 'entrar', $credenciais);
    }
    return $sessaoAtendimento;
}

$compradoraAuditoria = entrarAtendimento($outraConta);
$canalAuditoria = contaHttp($compradoraAuditoria, 'conversaAbrir', ['oferta'=>$oferta]);
contaHttp($compradoraAuditoria, 'mensagemEnviar', $canalAuditoria + [
    'chave'=>bin2hex(random_bytes(16)), 'texto'=>'Mensagem particular do ensaio.',
]);
configEnsaio('Contas',$cfgDemoConta);
$pdo->exec('USE ensaio_ficticio');
try {
    $loginRita = ['email' => 'rita-atendimento@example.invalid', 'senha' => bin2hex(random_bytes(18))];
    $loginAna = ['email' => 'ana-atendimento@example.invalid', 'senha' => bin2hex(random_bytes(18))];
    $atendenteRita = entrarAtendimento($loginRita, 'Atendente Rita');
    $atendenteAna = entrarAtendimento($loginAna, 'Atendente Ana');
    $clienteE07 = entrarAtendimento($loginE06);
    $ritaE07 = e05DemoId('banca-rita');
    $anaE07 = e05DemoId('banca-ana');
    $ofertaE07 = e05DemoId('oferta-acai-rita');
    $associar = $pdo->prepare("INSERT INTO agb_membro (conta,banca,papel)
        SELECT id,UNHEX(?),'atendente' FROM agb_conta WHERE email=?");
    $associar->execute([$ritaE07,$loginRita['email']]);
    $associar->execute([$anaE07,$loginAna['email']]);
    contaHttp($atendenteRita,'perfil',['espaco'=>'vendedor','banca'=>$ritaE07]);
    contaHttp($atendenteAna,'perfil',['espaco'=>'vendedor','banca'=>$anaE07]);
    $anonimoE07 = [];
    contaHttp($anonimoE07,'estado');

    $cotacao = ['oferta'=>$ofertaE07,'revisao'=>1,'pacotes'=>3];
    $c = contaHttp($anonimoE07,'cotacaoCalcular',$cotacao);
    conferir($c['total'] === 6900 && $c['subtotal'] === 6900 && $c['encargos'] === 0 && $c['quantidade'] === 3000
        && $c['unidade'] === 'g' && $c['lote'] === e05DemoId('lote-acai-rita') && $c['validade'] <= $c['limite'],
        'N02 cotação por pacotes, termos da oferta e retirada');
    contaHttp($anonimoE07,'cotacaoCalcular',['pacotes'=>0]+$cotacao,422);
    contaHttp($anonimoE07,'cotacaoCalcular',['pacotes'=>30]+$cotacao,409);
    contaHttp($anonimoE07,'cotacaoCalcular',['revisao'=>2]+$cotacao,409);
    contaHttp($anonimoE07,'cotacaoCalcular',['modalidade'=>'entrega']+$cotacao,422);
    $modalidade = $pdo->prepare('UPDATE agb_oferta_termos SET modalidade=? WHERE oferta=UNHEX(?)');
    $modalidade->execute(['entrega_a_combinar',$ofertaE07]);
    $c = contaHttp($clienteE07,'cotacaoCalcular',['modalidade'=>'entrega']+$cotacao);
    conferir($c['total'] === null && $c['encargos'] === null && $c['subtotal'] === 6900, 'T12 frete desconhecido');
    conferir(contaHttp($clienteE07,'cotacaoCalcular',$cotacao)['total'] === 6900, 'T12 retirada com total conhecido');
    $modalidade->execute(['retirada',$ofertaE07]);

    $estoque = $pdo->query('SELECT SUM(saldo) FROM agb_estoque')->fetchColumn();
    $movimentos = $pdo->query('SELECT COUNT(*) FROM agb_movimento')->fetchColumn();
    contaHttp($anonimoE07,'conversaAbrir',['oferta'=>$ofertaE07],401);
    $canalE07 = contaHttp($clienteE07,'conversaAbrir',['oferta'=>$ofertaE07]);
    conferir($canalE07 === contaHttp($clienteE07,'conversaAbrir',['oferta'=>$ofertaE07]), 'retomada do mesmo canal');
    conferir(!contaHttp($atendenteRita,'conversas',['banca'=>$ritaE07])['conversas'], 'canal vazio fora da caixa da banca');
    $envio = $canalE07 + ['chave'=>bin2hex(random_bytes(16)), 'texto'=>"Olá!\nA retirada pode ser nesse horário? <strong>literal</strong>"];
    contaHttp($clienteE07,'mensagemEnviar',$envio,403,['csrf'=>'invalido']);
    contaHttp($clienteE07,'mensagemEnviar',$envio,403,['origem'=>'https://outra.invalid']);
    contaHttp($clienteE07,'mensagemEnviar',['texto'=>' ']+$envio,422);
    $m = contaHttp($clienteE07,'mensagemEnviar',$envio)['mensagem'];
    conferir($m === contaHttp($clienteE07,'mensagemEnviar',$envio)['mensagem'] && $m['numero'] === 1,
        'chave retorna o mesmo efeito após perda da resposta');
    contaHttp($clienteE07,'mensagemEnviar',['texto'=>'Outro texto']+$envio,409);
    contaHttp($atendenteAna,'mensagens',$canalE07+['banca'=>$ritaE07],403);
    contaHttp($atendenteAna,'mensagens',$canalE07+['banca'=>$anaE07],404);
    contaHttp($atendenteAna,'mensagemEnviar',$envio,404);
    conferir(count(contaHttp($atendenteRita,'conversas',['banca'=>$ritaE07])['conversas']) === 1,'caixa da banca');
    $lidas = contaHttp($atendenteRita,'mensagens',$canalE07+['banca'=>$ritaE07]);
    conferir($lidas['mensagens'] === [$m] && $lidas['canal']['oferta'] === $ofertaE07 && $m['enviada'] && $m['nome'] === 'Compradora de teste',
        'canal, oferta, autor e hora');
    $resposta = $canalE07 + ['chave'=>bin2hex(random_bytes(16)), 'texto'=>'Sim, no horário publicado.', 'banca'=>$ritaE07];
    $m2 = contaHttp($atendenteRita,'mensagemEnviar',$resposta)['mensagem'];
    conferir($m2['numero'] === 2 && $m2['lado'] === 'banca'
        && contaHttp($clienteE07,'mensagens',$canalE07+['depois'=>1])['mensagens'] === [$m2], 'leitura incremental');
    conferir(contaHttp($clienteE07,'mensagens',$canalE07+['antes'=>2])['mensagens'] === [$m], 'página anterior exclui a borda');

    $suspender = $pdo->prepare("UPDATE agb_banca_perfil SET estado=? WHERE banca=UNHEX(?)");
    $suspender->execute(['suspensa',$ritaE07]);
    contaHttp($clienteE07,'mensagemEnviar',['chave'=>bin2hex(random_bytes(16))]+$envio,409);
    conferir(contaHttp($clienteE07,'mensagemEnviar',$envio)['mensagem'] === $m, 'reconciliação de mensagem após suspensão');
    contaHttp($anonimoE07,'cotacaoCalcular',$cotacao,404);
    $suspender->execute(['habilitada',$ritaE07]);
    $membro = $pdo->prepare('UPDATE agb_membro SET ativo=? WHERE banca=UNHEX(?)');
    $membro->execute([0,$ritaE07]);
    contaHttp($atendenteRita,'mensagemEnviar',$resposta,403);
    contaHttp($atendenteRita,'mensagens',$canalE07+['banca'=>$ritaE07],403);
    $membro->execute([1,$ritaE07]);

    $multi = curl_multi_init();
    $pedidos = [];
    foreach ([[$clienteE07,$envio], [$atendenteRita,$resposta]] as $i => [$cliente,$pedido]) {
        $req = curl_init("$origemConta/feira/acesso.php");
        curl_setopt_array($req, [CURLOPT_POST=>true, CURLOPT_RETURNTRANSFER=>true, CURLOPT_CAINFO=>"$lab/ca.crt", CURLOPT_TIMEOUT=>8,
            CURLOPT_HTTPHEADER=>['Origin: ' . $origemConta,'Content-Type: application/json',
                'Cookie: ' . $cliente['cookie'], 'X-CSRF-Token: ' . $cliente['csrf']],
            CURLOPT_POSTFIELDS=>json_encode(['acao'=>'mensagemEnviar','chave'=>bin2hex(random_bytes(16)), 'texto'=>"Envio paralelo $i"]
                + $pedido, JSON_THROW_ON_ERROR)]);
        curl_multi_add_handle($multi, $req);
        $pedidos[] = $req;
    }
    do {
        conferir(curl_multi_exec($multi, $ativas) === CURLM_OK, 'mensagens concorrentes');
        if ($ativas) {
            curl_multi_select($multi, 0.1);
        }
    } while ($ativas);
    foreach ($pedidos as $req) {
        conferir(curl_getinfo($req,CURLINFO_RESPONSE_CODE) === 200,'ambos os envios aceitos');
        curl_multi_remove_handle($multi,$req);
    }
    conferir(array_column(contaHttp($clienteE07,'mensagens',$canalE07+['depois'=>2])['mensagens'],'numero') === [3,4],
        'numeração de mensagens avança sem lacunas na concorrência');

    contaHttp($clienteE07,'favorito',['id'=>$ofertaE07,'revisao'=>1,'ativo'=>true]);
    conferir($pdo->query('SELECT COUNT(*) FROM agb_mensagem')->fetchColumn() === 4
        && $pdo->query('SELECT COUNT(*) FROM agb_favorito')->fetchColumn() === 1
        && $pdo->query('SELECT SUM(saldo) FROM agb_estoque')->fetchColumn() === $estoque
        && $pdo->query('SELECT COUNT(*) FROM agb_movimento')->fetchColumn() === $movimentos, 'T13 contato sem compromisso');
    $auditoria = $pdo->prepare("SELECT COUNT(*) FROM agb_evento_acesso WHERE recurso=? AND acao IN ('mensagens','mensagemEnviar') AND motivo='conversaIndisponivel'");
    $auditoria->execute(['conversa:' . $canalE07['id']]);
    conferir($auditoria->fetchColumn() === 2 && !str_contains(file_get_contents("$lab/api.log"), 'Sim, no horário publicado.'),
        'tentativas recusadas deixam trilha sem texto da conversa');
    echo "OK · E07.1 HTTPS · conversa privada, autoria, versão, idempotência, revogação, cotação, entrega a combinar e estoque preservado.\n";
} finally {
    configEnsaio('Contas',$cfgConta);
    $pdo->exec('USE ensaio');
}
