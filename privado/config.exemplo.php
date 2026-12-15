<?php
// Faça uma cópia com o nome config.php SOMENTE no diretório privado do teste.
// Se a senha contiver apóstrofo ou barra invertida, escape com barra invertida.
// Gere a chave no INICIO.html local. Confirme os caminhos no painel da hospedagem.
return [
    'ambiente' => 'homologacao', // desenvolvimento, teste ou homologacao. Sonda proibida em producao.
    'dominio' => '', // Somente o subdomínio de teste. Sem https:// nem barra.
    'chave' => '',   // 48 caracteres hexadecimais aleatórios, diferentes da senha MySQL.
    'servidor' => 'localhost',
    'porta' => 3306,
    'banco' => '',
    'usuario' => '',
    'senha' => '',
];
