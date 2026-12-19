<?php
declare(strict_types=1);

function cabecalhoAgrobanc(string $tela, string $local = '', ?array $busca = null): void
{
?>
<header class="topo-feira"><div class="linha">
<a class="marca" href="index.php" aria-label="Agrobanc, início">
<svg viewBox="0 0 64 64" width="52" height="52" aria-hidden="true">
<path stroke="#eda914" stroke-width="3" stroke-linecap="round" d="M32 3v6M21 6l2 5M11 13l4 4M5 24l6 1M43 6l-2 5M53 13l-4 4M59 24l-6 1"/>
<path fill="#f8b829" d="M15 30a17 17 0 0 1 34 0Q32 25 15 30"/>
<path fill="#83b737" d="M2 34Q18 28 31 33Q19 38 12 48Q5 42 2 34M15 51Q30 30 60 30Q35 38 25 57Q20 56 15 51"/>
<path fill="#328044" d="M29 58Q40 38 62 33Q56 47 49 54Q39 60 29 58"/>
</svg><span>Agrobanc<?php if ($local !== ''): ?><small><?= htmlspecialchars($local, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small><?php endif ?></span></a>
<?php if ($tela === 'feira'): ?>
<nav class="atalhos" aria-label="Conta e favoritos">
<a class="camera" href="publicar.php" aria-label="Publicar produto"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M3 7h4l2-3h6l2 3h4v13H3z"/><circle cx="12" cy="13" r="4"/></svg></a>
<details class="menu"><summary aria-label="Menu da feira">⋮</summary><div><a href="conta.php">Minha conta</a><a href="index.php#favoritos" data-painel>Favoritos</a></div></details></nav>
<?php else: ?><a class="voltar-cabecalho" href="index.php" data-retomar-feira>Voltar à feira</a><?php endif ?>
</div>
<?php if ($busca !== null): ?>
<div class="campo busca-fixa">
<button class="buscar-feira" type="submit" form="filtros-feira" name="ordem" value="<?= htmlspecialchars($busca['ordem'], ENT_QUOTES, 'UTF-8') ?>" aria-label="Buscar ofertas">
<svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><circle cx="10" cy="10" r="7"/><path d="m15 15 6 6"/></svg>
</button>
<input type="search" form="filtros-feira" name="q" aria-label="Pesquisar ofertas" placeholder="Pesquisar ofertas" value="<?= htmlspecialchars($busca['q'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>" maxlength="80">
</div>
<?php endif ?>
</header>
<?php
}

function rodapeAgrobanc(string $tela): void
{
?>
<footer class="barra-paginas">
<nav aria-label="Navegação principal">
<?php foreach (['index'=>'Feira', 'atendimento'=>'Conversas', 'publicar'=>'Publicar', 'conta'=>'Minha conta'] as $destino => $rotulo): ?>
<a href="<?= $destino ?>.php"<?= $destino === $tela ? ' aria-current="page"' : '' ?><?= $destino === 'index' ? ' data-retomar-feira' : '' ?>><?= $rotulo ?></a>
<?php endforeach ?>
</nav>
</footer>
<?php
}
