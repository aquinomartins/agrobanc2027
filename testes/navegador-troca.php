<?php
declare(strict_types=1);

function abrirE06(string $caminho): void
{
    global $sessao, $origemConta;
    driver("$sessao/url", ['url' => "$origemConta/feira/$caminho"]);
}

function capturarE06(string $tela, int $largura, bool $paginaInteira = true): void
{
    $dir = getenv('AGROBANC_CAPTURAS');
    if ($dir === false || !is_dir($dir)) {
        return;
    }
    $opcoes = ['format'=>'webp','quality'=>82];
    if ($paginaInteira) {
        $opcoes['captureBeyondViewport'] = true;
        $opcoes['clip'] = ['x'=>0,'y'=>0,'width'=>$largura,'height'=>js("return document.documentElement.scrollHeight"),'scale'=>1];
    }
    $r = cdpConta('Page.captureScreenshot', $opcoes);
    conferir(file_put_contents("$dir/$tela-$largura.webp", base64_decode($r['data'], true)) > 100, 'captura');
}

function aguardarTroca(int $numero): void
{
    aguardar(fn() => js("return Number(document.querySelector('[data-par]')?.dataset.revisao) === arguments[0]", [$numero]), 'nova revisão');
}

configEnsaio('Feira', ['dominio' => $cfgDemoConta['dominio']] + $cfgDemoFeira);
configEnsaio('Contas', $cfgDemoConta);
$pdo->exec('USE ensaio_ficticio');
try {
    $pausar = $pdo->prepare('UPDATE agb_publicacao SET liberada=? WHERE oferta_id=UNHEX(?)');
    $pausar->execute([0,e05DemoId('oferta-pera-joao')]);
    $pausar->execute([0,e05DemoId('oferta-ovos-ines')]);
    abrirE06('conta.php');
    aguardar(fn() => js("return !!document.querySelector('[name=email]')"), 'entrada da compradora');
    passoConta("await salvar('entrar', arguments[0], '')", [$loginE06]);
    passoConta("await api('estatistica', {valor:'unitario'})");
    abrirE06('index.php');
    js("document.querySelector('.categorias-feira button[value]:not([value=\"\"])').click()");
    aguardar(fn() => js("return !!new URL(location.href).searchParams.get('categoria') &&
        document.querySelector('.categorias-feira button[aria-pressed=true]').value===new URL(location.href).searchParams.get('categoria')"), 'categoria ativa');
    js("document.querySelector('.categorias-feira button[value=\"\"]').click()");
    aguardar(fn() => js("return document.querySelector('.categorias-feira button[value=\"\"]').getAttribute('aria-pressed')==='true'"), 'todas as categorias');
    foreach ([320,360,390,637,768,1024,1440] as $largura) {
        cdpConta('Emulation.setDeviceMetricsOverride', ['width' => $largura, 'height' => 860,'deviceScaleFactor' => 1,'mobile' => $largura < 700]);
        abrirE06('index.php?preferencia=sabado');
        conferir(js("return document.querySelectorAll('article').length===6 && document.documentElement.scrollWidth<=innerWidth &&
            [...document.querySelectorAll('.produto')].every(g=>{
                const cartoes=g.querySelectorAll('.dupla-feira article');
                const [esq,dir]=[...cartoes].map(c=>c.getBoundingClientRect());
                const [antes,depois]=[g.querySelector('.fala.pos0'),g.querySelector('.fala.pos1')];
                return esq.top===dir.top && esq.right<=dir.left && esq.bottom===dir.bottom
                    && antes.getBoundingClientRect().bottom<=esq.top && depois.getBoundingClientRect().top>=dir.bottom
                    && antes.querySelector('strong').textContent===cartoes[0].querySelector('[data-banca-abrir]').textContent
                    && depois.querySelector('strong').textContent===cartoes[1].querySelector('[data-banca-abrir]').textContent
                    && esq.left===g.getBoundingClientRect().left && dir.right===g.getBoundingClientRect().right
                    && g.querySelector('aside').getBoundingClientRect().top>=depois.getBoundingClientRect().bottom
                    && [...cartoes].every(c=>{
                        const banca=c.querySelector('.dados > span').getBoundingClientRect();
                        const foto=c.querySelector('.miniatura').getBoundingClientRect();
                        const nome=c.querySelector('.dados > strong').getBoundingClientRect();
                        const descricao=c.querySelector('.composicao-oferta').getBoundingClientRect();
                        const trocar=c.querySelector('[data-trocar]')?.getBoundingClientRect();
                        const ver=c.querySelector('.cta').getBoundingClientRect();
                        const salvar=c.querySelector('[data-salvar]');
                        return banca.bottom<=foto.top && foto.bottom<=nome.top && nome.bottom<=descricao.top
                            && salvar.querySelector('.acao-favorito') && salvar.textContent.trim()===''
                            && (!trocar || (trocar.top===ver.top && trocar.right<=ver.left));
                    });
            })"), "duas colunas e recados correspondentes a $largura px");
        $resumoOvos = js("const ovos=[...document.querySelectorAll('.produto')].find(s=>s.querySelector('h2').textContent.includes('Ovos'));
            const m=[...ovos.querySelectorAll('[data-metrica=unitario] meter')];
            const analise=ovos.querySelector('.analise-expansivel'), resumo=analise.querySelector('summary');
            const vencedor=resumo.querySelector('.analise-banca');
            return {
                recolhida: !analise.open, banca: vencedor.title, inicial: vencedor.textContent,
                economia: resumo.querySelector('.analise-ganho').textContent.trim(), altura: resumo.getBoundingClientRect().height,
                destaque: ovos.querySelector('.barra.em-vantagem').textContent.includes('Lia'),
                grafico: ovos.textContent.includes('R$ 4 a menos por dúzia') && ovos.textContent.includes('20% abaixo') &&
                    m.every(e=>e.min===0 && e.max===2000) && m.map(e=>e.value).sort().join() === '1600,2000'
            } ");
        conferir($resumoOvos['recolhida'] && $resumoOvos['banca'] === 'Lia' && $resumoOvos['inicial'] === 'L' &&
            $resumoOvos['economia'] === '-R$ 4 / dúzia' && $resumoOvos['altura'] <= 48 &&
            $resumoOvos['destaque'] && $resumoOvos['grafico'], "T02 a $largura px · " . json_encode($resumoOvos));
        js("document.querySelectorAll('img').forEach(i=>i.loading='eager')");
        aguardar(fn() => js("return [...document.images].every(i=>i.complete && i.naturalWidth)"), 'fotos da feira');
        capturarE06('feira',$largura);
        js("const pera=[...document.querySelectorAll('.produto')].find(s=>s.querySelector('h2').textContent.includes('Pera'));
            if (arguments[0] === 390) {
                pera.querySelector('.analise-expansivel > summary').click();
                pera.querySelector('.referencia-par summary').click();
                if (!pera.querySelector('.referencia-par').open) throw new Error('Identificador fechado');
                pera.querySelector('.analise-link').click();
            } else pera.querySelector('h2 a').click()", [$largura]);
        aguardar(fn() => js("return !!document.querySelector('.comparador')"), 'comparar a pera');
        conferir(js("const h=[...document.querySelectorAll('.comparador h3')].map(e=>e.getBoundingClientRect());
            return h[0].top===h[1].top && h[0].right <= h[1].left && document.documentElement.scrollWidth<=innerWidth &&
                document.querySelector('aside').textContent.includes('R$ 2 a menos por kg') && document.querySelector('aside').textContent.includes('8% abaixo')"), "T03 comparação $largura");
        aguardar(fn() => js("return [...document.images].every(i=>i.complete && i.naturalWidth)"), 'fotos do comparador');
        capturarE06('comparador',$largura);
        js("document.querySelector('.comparador .cta').click()");
        aguardar(fn() => js("return !!document.querySelector('.loja-oferta:target')"), 'loja correta');
        conferir(js("return document.querySelector('.loja-titulo h1').textContent==='Rita' && document.querySelector(':target').textContent.includes('Sábado') &&
            document.querySelectorAll(':target .loja-fotos img').length===2 && document.documentElement.scrollWidth<=innerWidth &&
            document.querySelector(':target [data-salvar] .acao-favorito') &&
            document.querySelector(':target [data-salvar]').getAttribute('aria-label').startsWith('Salvar oferta')"), 'T03 fotos, retirada e favorito por ícone');
        js("document.querySelectorAll('img').forEach(i=>i.loading='eager')");
        aguardar(fn() => js("return [...document.images].every(i=>i.complete && i.naturalWidth)"), 'fotos da loja');
        capturarE06('loja',$largura);
    }
    cdpConta('Emulation.setDeviceMetricsOverride',['width'=>390,'height'=>844,'deviceScaleFactor'=>1,'mobile'=>true]);
    abrirE06('index.php?q=acai&preferencia=sabado');
    js("document.querySelector('[data-par]').dataset.vencida='1'; document.querySelector('[data-banca-abrir]').click()");
    aguardar(fn() => js("return document.querySelector('.loja-titulo h1')?.textContent === 'Rita'"), 'banca individual');
    conferir(js("const ofertas = Array.from(document.querySelectorAll('.loja-oferta'));
        return !location.search.includes('detalhe=') && ofertas.some(o=>o.querySelector('h2').textContent.includes('Polpa'))
            && ofertas.some(o=>o.querySelector('h2').textContent.includes('Pera'))
            && ofertas.every(o=>o.querySelector('.fala strong').textContent==='Rita')"), 'banca mostra seu próprio catálogo');
    js("Array.from(document.querySelectorAll('.loja-oferta')).find(a => a.textContent.includes('Polpa')).querySelector('a[href*=detalhe]').click()");
    aguardar(fn() => js("return document.querySelectorAll('.ofertas-semelhantes [data-trocar]').length === 1"), 'detalhe com oferta fixa');
    conferir(js("return document.querySelectorAll('.loja-oferta').length === 1 && document.documentElement.scrollWidth <= innerWidth"),
        'detalhe em 390 px');
    js("const p=document.querySelector('.ofertas-semelhantes [data-par]');window.fixa=p.querySelector('[data-posicao=\"1\"]').dataset.oferta;
        window.alternativa=p.querySelector('[data-posicao=\"2\"]').dataset.oferta;p.querySelector('[data-trocar]').click()");
    aguardarTroca(2);
    conferir(js("const p=document.querySelector('.ofertas-semelhantes [data-par]');return p.querySelector('[data-posicao=\"1\"]').dataset.oferta===fixa
        && p.querySelector('[data-posicao=\"2\"]').dataset.oferta!==alternativa && p.querySelectorAll('[data-trocar]').length===1"),
        'troca muda só a oferta semelhante');
    abrirE06('index.php?q=acai&preferencia=sabado');
    conferir(js("const resumo=document.querySelector('.analise-expansivel > summary');
        return resumo.querySelector('.analise-banca').title==='Ana' && resumo.querySelector('.analise-ganho').textContent.includes('-R$ 5')"),
        'a banca mais barata é destacada mesmo na segunda posição');
    capturarE06('analise-recolhida',390,false);
    js("window.origemAnalise=performance.timeOrigin; document.querySelector('.analise-expansivel > summary').click()");
    aguardar(fn() => js("const quadro=document.querySelector('.quadro-analise');
        return quadro.querySelector('details').open && performance.timeOrigin===origemAnalise &&
            quadro.getBoundingClientRect().bottom<=document.querySelector('.barra-conversa').getBoundingClientRect().top &&
            quadro.querySelectorAll('meter').length>=2"), 'análise aberta na própria conversa, acima da barra');
    capturarE06('analise-expandida',390,false);
    conferir(js("const painel=document.querySelector('.analise-expansivel'); painel.querySelector('summary').click(); return !painel.open"),
        'segundo toque recolhe a análise');
    driver("$sessao/execute/async", ['args'=>[], 'script'=>
        "const pronto = arguments[arguments.length-1]; document.querySelector('.analise-expansivel > summary').click();
        requestAnimationFrame(() => requestAnimationFrame(pronto));"]);
    $bandeira = '[data-posicao="2"] [data-salvar]';
    js("const b=document.querySelector(arguments[0]); b.scrollIntoView({block:'center'}); window.yFavorito=scrollY", [$bandeira]);
    clicarFeira($bandeira);
    aguardar(fn() => js("return document.querySelector(arguments[0]).getAttribute('aria-pressed')==='true' &&
        document.querySelector('.aviso-favorito').textContent.includes('Oferta salva.') && Math.abs(scrollY-yFavorito)<2", [$bandeira]),
        'Ana salva sem movimentar a feira');
    clicarFeira($bandeira);
    aguardar(fn() => js("return document.querySelector(arguments[0]).getAttribute('aria-pressed')==='false' &&
        document.querySelector('.aviso-favorito').textContent.includes('Oferta removida') && Math.abs(scrollY-yFavorito)<2", [$bandeira]),
        'favorito removido sem movimentar a feira');
    js("window.redeAntesDoFavorito=window.fetch; window.fetch=(url,opcoes)=>opcoes?.body?.includes('\"acao\":\"favorito\"')
        ? Promise.resolve(new Response(JSON.stringify({erro:'indisponivel'}),{status:503})) : redeAntesDoFavorito(url,opcoes)");
    clicarFeira($bandeira);
    aguardar(fn() => js("return document.querySelector(arguments[0]).getAttribute('aria-pressed')==='false' &&
        document.querySelector('.aviso-favorito').textContent.includes('indisponível') && Math.abs(scrollY-yFavorito)<2", [$bandeira]),
        'falha ao salvar mantém a oferta e a bandeira desmarcada');
    js("window.fetch=redeAntesDoFavorito");
    clicarFeira($bandeira);
    aguardar(fn() => js("return document.querySelector(arguments[0]).getAttribute('aria-pressed')==='true'", [$bandeira]), 'Ana salva novamente');
    js("window.realFetch=window.fetch.bind(window); window.chamadas=0;
        window.fetch=async (...args)=>{const r=await realFetch(...args);
        if(args[1]?.body?.includes('\"trocar\"')){chamadas++;await new Promise(resolve=>window.liberar=resolve)}return r};
        window.origemPagina=performance.timeOrigin;
        const [a,b]=document.querySelectorAll('[data-trocar]'); b.scrollIntoView({block:'center'}); b.focus();window.yAntes=b.getBoundingClientRect().top;
        b.click();b.click();a.click()");
    aguardar(fn() => js("return typeof liberar==='function'"), 'resposta retida na rede');
    conferir(js("return chamadas===1 && document.querySelector('[data-posicao=\"2\"]').getAttribute('aria-busy')==='true' &&
        document.querySelector('[data-posicao=\"1\"]').textContent.includes('Rita')"), 'duplo toque na espera');
    js("liberar()");
    aguardarTroca(2);
    conferir(js("const g=document.querySelector('[data-par]'),b=g.querySelector('[data-posicao=\"2\"]');
        return performance.timeOrigin===origemPagina && g.querySelector('.fala.pos1').textContent.includes('Bia') &&
        b.textContent.includes('R$ 21') && b.querySelector('img').src.includes(b.dataset.oferta) &&
        document.activeElement===b.querySelector('[data-trocar]') && Math.abs(document.activeElement.getBoundingClientRect().top-yAntes)<4 &&
        g.querySelector('.analise-expansivel').open && g.querySelector('.analise-banca').title==='Bia' &&
        g.querySelector('.analise-ganho').textContent.includes('-R$ 2') &&
        g.textContent.includes('8,7%') && location.search.includes('preferencia=sabado') && chamadas===1"), 'X11 troca atômica com foco, rolagem e análise aberta');
    js("window.fetch=realFetch; document.querySelector('[data-painel]').click()");
    aguardar(fn() => js("return document.querySelector('[data-colecao]').textContent.includes('Ana')"), 'favorito consultável após troca');
    js("document.querySelector('#favoritos').open=false; document.querySelector('[data-posicao=\"2\"] [data-trocar]').click()");
    aguardarTroca(3);
    conferir(js("return document.querySelector('[data-posicao=\"2\"]').textContent.includes('Ana')
        && document.querySelector('.estado-par.sucesso').textContent==='Oferta atualizada.'
        && getComputedStyle(document.querySelector('.estado-par.sucesso')).backgroundColor==='rgb(226, 242, 231)'"),
        'ciclo volta à Ana com confirmação verde');
    abrirE06('index.php?q=acai&ordem=preco');
    js("const original=window.fetch.bind(window); let perder=true; window.fetch=async(...a)=>{const r=await original(...a);
        if(perder && a[1]?.body?.includes('\"trocar\"')){perder=false;throw Error()}return r};document.querySelector('[data-trocar]').click()");
    aguardar(fn() => js("return document.querySelector('.estado-par').textContent.includes('mesma solicitação')"), 'reconciliação pendente');
    js("document.querySelector('[data-trocar]').click()");
    aguardarTroca(2);
    js("window.soltar=null; const normal=window.fetch; window.fetch=async(...a)=>{const r=await normal(...a);
        if(a[1]?.body?.includes('\"trocar\"'))await new Promise(resolve=>window.soltar=resolve);return r};
        document.querySelector('[data-trocar]').click()");
    aguardar(fn() => js("return !!window.soltar"), 'inverter resposta da troca e busca');
    js("document.querySelector('[name=q]').value='ovos';document.querySelector('form.busca').requestSubmit()");
    aguardar(fn() => js("return document.querySelector('.produto h2')?.textContent.includes('Ovos')"), 'novo filtro aplicado');
    js("window.soltar()");
    conferir(js("return location.search.includes('q=ovos') && document.querySelector('.produto h2').textContent.includes('Ovos')"), 'ignorar resposta da geração anterior');
    js("document.querySelector('article img').src='foto.php?id=ausente'");
    aguardar(fn() => js("return document.querySelector('article .miniatura').textContent.includes('Foto indisponível')"), 'foto indisponível');
    cdpConta('Emulation.setDeviceMetricsOverride',['width'=>320,'height'=>840,'deviceScaleFactor'=>1,'mobile'=>true]);
    conferir(js("document.documentElement.style.fontSize='200%';return document.documentElement.scrollWidth<=innerWidth"), '320 px com texto ampliado');
    $atualizacoes = $retornos = [];
    for ($amostra = 1; $amostra <= 20; $amostra++) {
        abrirE06("index.php?q=acai&preferencia=sabado&unidade=g&quantidade=$amostra");
        $tempo = driver("$sessao/execute/async", ['args' => [], 'script' => <<<'JS'
            const fim = arguments[arguments.length-1], grade = document.querySelector('.grade');
            const botao = grade.querySelector('[data-posicao="2"] [data-trocar]');
            botao.scrollIntoView({block:'center'});
            const inicio = performance.now();
            const obs = new MutationObserver(() => {
                if (grade.querySelector('[data-revisao="2"]')) {
                    obs.disconnect();
                    requestAnimationFrame(() => fim([retorno,performance.now()-inicio]));
                }
            });
            obs.observe(grade,{childList:true});
            const rotulo = botao.textContent;
            botao.click();
            const retorno = botao.textContent !== rotulo && botao.closest('article').ariaBusy === 'true'
                ? performance.now()-inicio : null;
            JS]);
        conferir(is_array($tempo) && is_numeric($tempo[0]) && $tempo[1] >= $tempo[0], 'medição da troca');
        $retornos[] = $tempo[0];
        $atualizacoes[] = $tempo[1];
    }
    abrirE06('index.php?q=acai&semAcucar=1');
    conferir(js("return document.querySelectorAll('.grade-feira article').length===1 &&
        !document.querySelector('.dupla-feira') && document.querySelectorAll('.grade-feira .fala').length===1"),
        'uma oferta conserva cartão individual e recado');
    $datas = $pdo->query("SELECT oferta_id,revisao,inicio_utc FROM agb_oferta_revisao")->fetchAll(PDO::FETCH_NUM);
    $salvarData = $pdo->prepare('UPDATE agb_oferta_revisao SET inicio_utc=? WHERE oferta_id=? AND revisao=?');
    try {
        $pdo->exec("UPDATE agb_oferta_revisao r JOIN agb_oferta o ON o.id=r.oferta_id
            JOIN agb_lote l ON l.id=o.lote_id JOIN agb_produto p ON p.id=l.produto_id
            SET r.inicio_utc=UTC_TIMESTAMP(6)-INTERVAL (CASE
              WHEN p.nome LIKE 'Pera%' THEN 12 WHEN p.nome LIKE 'Ovos%' THEN 3 ELSE 0 END) DAY");
        cdpConta('Emulation.setDeviceMetricsOverride',['width'=>390,'height'=>844,'deviceScaleFactor'=>1,'mobile'=>true]);
        abrirE06('index.php?preferencia=sabado');
        conferir(js("const p=[...document.querySelectorAll('.grade-feira .produto')];
            return p[0].querySelector('h2').textContent.includes('Pera') &&
                p.at(-1).querySelector('h2').textContent.includes('açaí') &&
                p[0].querySelector('.dia-feira').textContent.includes(' de ') &&
                p.at(-1).querySelector('.dia-feira').textContent==='Hoje' &&
                p.every((e,i)=>i===0 || e.dataset.publicada>=p[i-1].dataset.publicada) &&
                p[0].querySelector('article').getBoundingClientRect().left === p[0].getBoundingClientRect().left"),
            'ordem de publicação, datas relativas e cartões sem recuo lateral');
        conferir(js("const recentes=document.querySelector('.grade-feira .produto:last-child').getBoundingClientRect();
            const barra=document.querySelector('.barra-conversa');
            return Math.abs(document.documentElement.scrollHeight - innerHeight - scrollY)<2
                && recentes.bottom<=barra.getBoundingClientRect().top
                && recentes.bottom>document.querySelector('.topo-feira').getBoundingClientRect().bottom
                && barra.querySelectorAll(':disabled').length===5
                && [...barra.querySelectorAll(':disabled')].map(e=>e.getAttribute('aria-label')).join()===
                    'Emoji,Mensagem,Anexar arquivo,Câmera,Microfone'"),
            'abertura nas ofertas recentes e barra com cinco controles inativos');
        capturarE06('feira-inicio-no-fim',390,false);
        js("window.inicioFeira=scrollY; window.scrollBy(0,-580)");
        aguardar(fn() => js("return scrollY < inicioFeira"), 'rolar para as ofertas antigas');
        conferir(js("return document.querySelector('.topo-feira').getBoundingClientRect().top===0 &&
            document.querySelector('.barra-conversa').getBoundingClientRect().bottom===innerHeight"),
            'cabeçalho e barra permanecem nas extremidades');
        js("document.querySelector('[name=q]').value='ovos';document.querySelector('form.busca').requestSubmit()");
        aguardar(fn() => js("return location.search.includes('q=ovos') &&
            Math.abs(document.documentElement.scrollHeight-innerHeight-scrollY)<2"), 'busca abre no fim do recorte');
        abrirE06('index.php#favoritos');
        conferir(js("return location.hash === '#favoritos' && !!document.querySelector('.barra-conversa')"), 'abertura por âncora mantém rota');
        abrirE06('index.php?preferencia=sabado');
        js("window.scrollTo(0,550)");
        aguardar(fn() => js("return Math.abs(scrollY-550)<2"), 'rolar conversa');
        conferir(js("return document.querySelector('.topo-feira').getBoundingClientRect().top===0 &&
            document.querySelector('.busca-fixa input').form.id==='filtros-feira'"), 'cabeçalho e busca fixos');
        $categoriasPaginacao = [];
        try {
            $publicadas = $pdo->query('SELECT u.oferta_id,u.revisao,p.unidade FROM agb_publicacao u
                JOIN agb_oferta o ON o.id=u.oferta_id JOIN agb_lote l ON l.id=o.lote_id JOIN agb_produto p ON p.id=l.produto_id')->fetchAll(PDO::FETCH_NUM);
            $criarCategoria = $pdo->prepare('INSERT INTO agb_categoria (id,nome,unidade,exige_acucar) VALUES (?,?,?,0)');
            $atribuirCategoria = $pdo->prepare('INSERT INTO agb_oferta_catalogo (oferta,revisao,categoria) VALUES (?,?,?)');
            foreach ($publicadas as [$ofertaId,$versao,$unidade]) {
                $categoria = random_bytes(16);
                $criarCategoria->execute([$categoria,'Categoria de paginação ' . bin2hex($categoria),$unidade]);
                $categoriasPaginacao[] = $categoria;
                $atribuirCategoria->execute([$ofertaId,$versao,$categoria]);
            }
            abrirE06('index.php');
            conferir(js("const mais=document.querySelector('.navegacao-conversa a');
                const primeira=document.querySelector('.grade-feira .produto');
                return mais?.textContent==='Ofertas mais antigas'
                    && mais.getBoundingClientRect().bottom<=primeira.getBoundingClientRect().top"),
                'página de ofertas antigas acessível acima da conversa');
            js("document.querySelector('.navegacao-conversa a').click()");
            aguardar(fn() => js("return new URL(location.href).searchParams.get('pagina')==='2' &&
                Array.from(document.querySelectorAll('.navegacao-conversa a')).some(a=>a.textContent==='Ofertas mais recentes')"),
                'página mais antiga oferece retorno às recentes');
        } finally {
            $retirarCategoria = $pdo->prepare('DELETE FROM agb_oferta_catalogo WHERE categoria=?');
            $excluirCategoria = $pdo->prepare('DELETE FROM agb_categoria WHERE id=?');
            foreach ($categoriasPaginacao as $categoria) {
                $retirarCategoria->execute([$categoria]);
                $excluirCategoria->execute([$categoria]);
            }
        }
    } finally {
        foreach ($datas as [$ofertaId, $versao, $inicio]) {
            $salvarData->execute([$inicio,$ofertaId,$versao]);
        }
    }
    sort($retornos);
    sort($atualizacoes);
    echo 'E06 · 20 trocas HTTPS locais, 320 px, p95 retorno ' . round($retornos[18],1) . ' ms, p95 atualização '
        . round($atualizacoes[18],1) . " ms (DOM e quadro seguinte).\n";
    echo "OK · E06 Chromium · três telas em sete larguras, T01–T03, favorito, troca, foco, rede e conciliação.\n";
} finally {
    configEnsaio('Feira',$leitura);
    configEnsaio('Contas',$cfgConta);
    $pdo->exec('USE ensaio');
}
