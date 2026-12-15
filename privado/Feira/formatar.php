<?php
declare(strict_types=1);

function h(string $v): string
{
    return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function dinheiro(int $v): string
{
    return 'R$ ' . number_format(intdiv($v, 100), 0, ',', '.') . ($v % 100 ? sprintf(',%02d', $v % 100) : '');
}

function medida(array $o): string
{
    $n = $o['conteudo'];
    if ($o['unidade'] === 'un') {
        return "$n un.";
    }
    if ($n % 1000 === 0) {
        return intdiv($n, 1000) . ($o['unidade'] === 'g' ? ' kg' : ' L');
    }
    return $n . ' ' . $o['unidade'];
}

function retirada(int $tempo): string
{
    $local = (new DateTimeImmutable("@$tempo"))->setTimezone(new DateTimeZone('America/Sao_Paulo'));
    $dia = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'][$local->format('w')];
    return $dia . ', ' . $local->format('d/m · H:i');
}
