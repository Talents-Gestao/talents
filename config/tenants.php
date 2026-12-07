<?php

/*
|--------------------------------------------------------------------------
| Inquilinos (white-label com admin próprio)
|--------------------------------------------------------------------------
|
| Cada inquilino é uma instalação isolada do sistema, servida pelo mesmo código e
| pelo mesmo deploy, sob um prefixo de caminho. O inquilino padrão (`talents`) é a
| operação da Talents na raiz do domínio, com a conexão, os cookies, o disco e o
| cache de sempre. Os demais têm banco próprio no mesmo servidor de banco (mesmo
| usuário e senha da conexão padrão), cookie, prefixo de cache, disco e chave de
| criptografia próprios. Não há dado compartilhado entre inquilinos.
|
| `database` nulo = nome do banco padrão + "_" + chave (ex.: talents_passeg).
| A marca aqui é o padrão; o Owner do inquilino a ajusta na tela de configurações.
|
*/

return [

    'default' => 'talents',

    'tenants' => [

        'talents' => [
            'path' => null,
            'brand' => [
                'name' => 'Talents',
                'legal_name' => 'Talents Gestão de Pessoas',
                'primary_color' => '#632a7e',
                'secondary_color' => null,
                'logo' => 'images/logo.png',
                'website' => 'www.talentsgestao.com',
                'contact_email' => 'contato@talentsgestao.com',
            ],
        ],

        'passeg' => [
            'path' => 'passeg',
            'database' => null,
            'brand' => [
                'name' => 'PASSEG',
                'legal_name' => 'PASSEG Segurança e Medicina do Trabalho',
                'primary_color' => '#1B2A4A',
                'secondary_color' => '#93C983',
                'logo' => null,
                'website' => null,
                'contact_email' => null,
            ],
        ],

    ],

];
