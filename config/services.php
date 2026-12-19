<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'summary_model' => env('ANTHROPIC_SUMMARY_MODEL', 'claude-haiku-5-5'),
    ],

    'whatsapp' => [
        // Cloud API da Meta. Token vazio desliga o download de mídia e o envio pela equipe.
        // Os números da empresa são dados (tabela whatsapp_numbers), cadastrados pelo painel.
        'token' => env('WHATSAPP_TOKEN'),
        // Quantas vezes uma mensagem de Marketing custa mais que uma de Utilidade, para o aviso do Chat.
        // Brasil, 2026: cerca de R$ 0,32 contra R$ 0,035 por mensagem. Zero = aviso sem número.
        'marketing_cost_factor' => (int) env('WHATSAPP_MARKETING_COST_FACTOR', 9),
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v23.0'),
    ],

    'openai' => [
        // Reserva da transcrição quando o Gemini falha. Se a OpenAI recusar o formato ogg, usar whisper-1.
        'key' => env('OPENAI_API_KEY'),
        'transcription_model' => env('OPENAI_TRANSCRIPTION_MODEL', 'gpt-transcribe'),
    ],

    'gemini' => [
        // Transcrição principal dos áudios do lead.
        'key' => env('GEMINI_API_KEY'),
        'transcription_model' => env('GEMINI_TRANSCRIPTION_MODEL', 'gemini-3.5-transcribe'),
    ],

    'n8n' => [
        // Segredo que o n8n manda no header X-Integration-Secret. Vazio desliga /api/integrations/* (404).
        'secret' => env('N8N_INTEGRATION_SECRET'),
        // Nome da IA gravado nas mensagens e notas que o n8n manda.
        'ai_name' => env('N8N_AI_NAME', 'Bela'),
        // Teto de segurança do histórico devolvido à Bela; a conversa inteira cabe em condições normais.
        'history_max_messages' => (int) env('N8N_HISTORY_MAX_MESSAGES', 500),
        // Máximo de mensagens da Bela por conversa; ao passar disso a conversa é entregue à equipe.
        'ai_message_limit' => (int) env('N8N_AI_MESSAGE_LIMIT', 30),
        // Webhook do n8n que dispara a resposta da Bela no simulador e no botão "Fazer a Bela responder" do Chat. Vazio desliga os dois.
        'simulation_webhook_url' => env('N8N_SIMULATION_WEBHOOK_URL'),
        // Tempo limite, em segundos, do disparo ao n8n.
        'simulation_timeout' => (int) env('N8N_SIMULATION_TIMEOUT', 5),
        // Motivos de fechamento que a Bela pode usar: chave da API => nome do motivo cadastrado.
        'closing_reasons' => [
            'price' => 'Preço',
            'disrespect' => 'Desrespeito',
            'no_reply' => 'Sem resposta',
            'other' => 'Outro',
        ],
    ],

    'bela' => [
        // Link das avaliações no Google que a Bela envia ao lead.
        'google_reviews_url' => env('BELA_GOOGLE_REVIEWS_URL'),
        // Texto do horário de atendimento que a Bela informa ao lead.
        'business_hours' => env('BELA_BUSINESS_HOURS') ?: 'em horário comercial',
        // Horas de silêncio do lead até a conversa ser encerrada por "Sem resposta".
        'silence_hours' => (int) env('BELA_SILENCE_HOURS', 24),
        'timezone' => 'America/Sao_Paulo',
        // Minutos de espera do lead sem resposta da Bela até o aviso (bela:watch-replies, a cada minuto).
        'reply_alert_minutes' => (int) env('BELA_REPLY_ALERT_MINUTES', 5),
        // Quem recebe o e-mail "A Bela não respondeu", separados por vírgula. Vazio: só o sino.
        'reply_alert_emails' => env('BELA_REPLY_ALERT_EMAILS'),
    ],

    'laratransfer' => [
        // URL base e token da API do LaraTransfer (consulta de transfers do cliente). Vazio desliga a consulta.
        'url' => env('LARATRANSFER_API_URL'),
        'token' => env('LARATRANSFER_API_TOKEN'),
        // Tempo limite, em segundos, da chamada ao LaraTransfer.
        'timeout' => (int) env('LARATRANSFER_API_TIMEOUT', 3),
        // Tempo limite, em segundos, de cada página da sincronização diária de clientes.
        'sync_timeout' => (int) env('LARATRANSFER_SYNC_TIMEOUT', 30),
        // Quantos transfers recentes do cliente trazer.
        'transfers_limit' => (int) env('LARATRANSFER_TRANSFERS_LIMIT', 10),
    ],

    'ai_fallback' => [
        // Intervalo mínimo, em minutos, entre alertas de falha da IA.
        'alert_every_minutes' => (int) env('AI_FALLBACK_ALERT_EVERY_MINUTES', 60),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
