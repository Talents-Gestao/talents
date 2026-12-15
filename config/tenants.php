<?php

/*
|--------------------------------------------------------------------------
| Inquilinos (white-label com admin próprio)
|--------------------------------------------------------------------------
|
| Cada inquilino é servido pelo mesmo código e pelo mesmo deploy, sob um prefixo de
| caminho. O inquilino padrão (`talents`) é a operação da Talents na raiz do domínio,
| com os cookies, o disco e o cache de sempre. Banco único: os dados de todos ficam
| no mesmo banco, cada registro com a coluna `tenant_key` (a chave abaixo), e cada
| inquilino só lê e grava os seus. Os demais têm cookie, prefixo de cache, disco e
| chave de criptografia próprios. Não há dado compartilhado entre inquilinos.
|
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
                // Cabeçalho dos e-mails: barra roxa com o logo inteiro em branco; o botão usa a mesma cor.
                'email' => [
                    'bar_color' => '#542168',
                    'accent' => '#542168',
                    'logo' => 'mail/talents-branco.png',
                    'logo_width' => 168,
                    'logo_height' => 66,
                ],
            ],
        ],

        'passeg' => [
            'path' => 'passeg',
            // Empresa cliente da Talents que é este inquilino, pelo CNPJ (comparado só pelos dígitos). Cada Acesso
            // dessa empresa em /admin vira um login no inquilino (App\Tenancy\TenantAccessProvisioner). Padrão: o CNPJ
            // da empresa PASSEG cadastrada em Clientes na produção (PASSEG SEGURANCA E MEDICINA DO TRABALHO LTDA);
            // PASSEG_COMPANY_CNPJ só sobrescreve (não precisa existir no Coolify).
            'client_company_cnpj' => env('PASSEG_COMPANY_CNPJ', '14.281.966/0001-59'),
            // Admin do inquilino (App\Tenancy\TenantModules): o menu mostra Clientes e NR-1, e as rotas do admin existem
            // só para eles. O resto, Configuração inclusive, responde 404, também para o Owner. Sem as chaves (Talents),
            // tudo como sempre. Marca (cor e logo) só por aqui, em 'brand'.
            'menu' => ['companies', 'nr1'],
            // E-mail: sem SMTP próprio, sai pelo SMTP da Talents (TenantMailFallback). 'from_name' é o nome do remetente de
            // todos os e-mails do inquilino. Opcional: 'from_address' fixa o endereço de envio; sem ele vale o endereço do
            // SMTP da Talents.
            'mail' => [
                'from_name' => 'PASSEG - NR-1',
            ],
            'allowed_modules' => ['nr1', 'companies'],
            // Módulos da empresa cliente que o inquilino marca no cadastro e na edição (CompanyModuleAccess); os demais
            // nascem desligados e o servidor ignora o que for enviado. Sem a chave (Talents), todos.
            'company_modules' => ['nr1'],
            // Obrigatórios: ficam sempre ligados, marcados e bloqueados na tela e forçados no servidor.
            'required_company_modules' => ['nr1'],
            'brand' => [
                'name' => 'PASSEG',
                'legal_name' => 'PASSEG Segurança e Medicina do Trabalho',
                'primary_color' => '#1B2A4A',
                'secondary_color' => '#93C983',
                // Logo padrão (public/); o enviado pelo Owner em Configuração › Marca o substitui. Só vale se o
                // arquivo existir. icon: versão quadrada para a barra recolhida (opcional; sem ela, o logo inteiro).
                'logo' => 'brands/passeg/logo.png',
                'icon' => 'brands/passeg/icon.png',
                'website' => null,
                'contact_email' => null,
                // Cabeçalho dos e-mails: não existe logo branco da PASSEG, então barra clara com o logo original
                // (azul-marinho sobre #F4F6FA). O botão usa a cor principal do inquilino.
                'email' => [
                    'bar_color' => '#F4F6FA',
                    'logo' => 'mail/passeg.png',
                    'logo_width' => 180,
                    'logo_height' => 49,
                ],
            ],
        ],

    ],

];
