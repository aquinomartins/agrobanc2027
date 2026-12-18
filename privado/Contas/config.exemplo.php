<?php
declare(strict_types=1);

// Copie para Contas/config.php fora da web. Conta distinta da leitura da feira.
return [
    'dominio' => 'www.agrobanc.com.br',
    'servidor' => 'localhost',
    'porta' => 3306,
    'banco' => '',
    'usuario' => '',
    'senha' => '',
    'remetente' => '',
    'segredo' => '', // 64 caracteres hexadecimais aleatórios exclusivos deste ambiente
    'chaves' => false, // habilitar só após conferir origem, HTTPS e compatibilidade
    'mecanismos_homologacao' => false, // somente em instalação dedicada de homologação
];
