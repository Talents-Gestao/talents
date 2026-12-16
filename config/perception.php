<?php

/*
| Boas-vindas com vídeo + questionário de percepção (PRD 7.14).
|
| Dois fluxos: o do empresário (modal no primeiro login de admins do /admin e de company_admin) e o do colaborador
| (página pública pelo link da empresa). Cada um tem o próprio vídeo e a própria lista de perguntas.
|
| Vídeo: MP4 H.264 + AAC com faststart (`ffmpeg -i in.mov -c:v libx264 -c:a aac -movflags +faststart out.mp4`),
| poster em JPG e legenda opcional em WebVTT (.vtt). Caminhos relativos a public/.
|
| Perguntas: `dimension` (chave estável, gravada com a resposta) e `text`; o termo entre asteriscos (*assim*) é
| destacado na tela. Escala única de 1 a 4. Trocar o texto não muda respostas gravadas; trocar ou remover uma
| dimensão muda o que entra no resultado (só as dimensões atuais são somadas).
*/

return [
    'scale' => [
        1 => 'Nunca',
        2 => 'Raramente',
        3 => 'Frequentemente',
        4 => 'Sempre',
    ],

    // Piso do grupo mínimo para exibir resultado de colaboradores: vale max(5, este valor) (Nr1GroupPrivacy).
    'min_group_size' => 5,

    'owner' => [
        // Vídeo final do empresário, o mesmo na Talents e na PASSEG (vertical 720×1280, H.264+AAC, faststart).
        'video' => [
            // -v2: nova versão do vídeo (dez/2026); o nome novo evita o arquivo antigo em cache no navegador.
            'src' => 'videos/empresario-talents-v2.mp4',
            'poster' => 'videos/empresario-talents-v2.jpg',
            'captions' => null,
        ],
        // Vídeo próprio por inquilino (chave do inquilino => src/poster/captions); vazio = todos usam o de cima.
        'video_by_tenant' => [],
        'intro' => 'Considere os últimos meses e responda com base no que você percebeu na sua empresa.',
        'questions' => [
            ['dimension' => 'demandas_sobrecarga', 'text' => 'Pensando em *Demandas e Sobrecarga*, com que frequência você percebeu situações que merecem atenção?'],
            ['dimension' => 'autonomia_organizacao', 'text' => 'No dia a dia da equipe, com que frequência você identificou dificuldades relacionadas à *Autonomia e Organização*?'],
            ['dimension' => 'lideranca_gestao', 'text' => 'Em relação à *Liderança e Gestão*, com que frequência surgiram situações que chamaram sua atenção?'],
            ['dimension' => 'seguranca_psicologica', 'text' => 'Ao observar a equipe, com que frequência você percebeu pontos de atenção em *Segurança Psicológica*?'],
            ['dimension' => 'relacionamentos_clima', 'text' => 'Com que frequência você identificou dificuldades em *Relacionamentos e Clima*?'],
            ['dimension' => 'esgotamento_saude_emocional', 'text' => 'Na rotina de trabalho, com que frequência você percebeu sinais de atenção ligados a *Esgotamento e Saúde Emocional*?'],
            ['dimension' => 'percepcao_organizacional', 'text' => 'Em *Percepção Organizacional*, com que frequência você percebe situações que podem enfraquecer a confiança da equipe na empresa?'],
        ],
    ],

    'employee' => [
        // Vídeo final do colaborador, o mesmo na Talents e na PASSEG (antes da pesquisa NR-1).
        'video' => [
            'src' => 'videos/colaborador.mp4',
            'poster' => 'videos/colaborador.jpg',
            'captions' => null,
        ],
        // TEXTO PROVISÓRIO: as perguntas do colaborador ainda não foram enviadas pela gestão. Trocar antes de ir à main.
        'intro' => '[TEXTO PROVISÓRIO] Considere os últimos meses e responda com base no que você viveu no seu trabalho.',
        'questions' => [
            ['dimension' => 'demandas_sobrecarga', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Demandas e Sobrecarga*.'],
            ['dimension' => 'autonomia_organizacao', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Autonomia e Organização*.'],
            ['dimension' => 'lideranca_gestao', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Liderança e Gestão*.'],
            ['dimension' => 'seguranca_psicologica', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Segurança Psicológica*.'],
            ['dimension' => 'relacionamentos_clima', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Relacionamentos e Clima*.'],
            ['dimension' => 'esgotamento_saude_emocional', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Esgotamento e Saúde Emocional*.'],
            ['dimension' => 'percepcao_organizacional', 'text' => '[TEXTO PROVISÓRIO] Pergunta do colaborador sobre *Percepção Organizacional*.'],
        ],
    ],

    // Rótulos das dimensões (resultado no admin).
    'dimensions' => [
        'demandas_sobrecarga' => 'Demandas e Sobrecarga',
        'autonomia_organizacao' => 'Autonomia e Organização',
        'lideranca_gestao' => 'Liderança e Gestão',
        'seguranca_psicologica' => 'Segurança Psicológica',
        'relacionamentos_clima' => 'Relacionamentos e Clima',
        'esgotamento_saude_emocional' => 'Esgotamento e Saúde Emocional',
        'percepcao_organizacional' => 'Percepção Organizacional',
    ],
];
