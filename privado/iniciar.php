<?php
declare(strict_types=1);

date_default_timezone_set('UTC');
foreach ([
    'Http/Falha', 'Auditoria/Registro', 'Configuracao/Ambiente', 'Persistencia/Conexao',
    'Acesso/Autorizacao', 'Acesso/Sessao', 'Diagnostico', 'Aplicacao/Sonda',
    'Http/Entrada', 'Http/Controlador', 'Dominio/Medidas', 'Nucleo/Contratos', 'Aplicacao/Executar',
] as $classe) {
    require_once __DIR__ . '/' . $classe . '.php';
}
