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
        // Nunca é enviado ao n8n: a chamada do sistema ao n8n usa só o segredo da plataforma, abaixo.
        'secret' => env('N8N_INTEGRATION_SECRET'),
        // Segredo da plataforma, um só para todas as empresas, que o sistema manda ao n8n no header
        // X-Platform-Secret. Vazio desliga o simulador e o botão "Fazer a IA responder", como a URL vazia.
        'platform_secret' => env('N8N_PLATFORM_SECRET'),
        // Nome da IA gravado nas mensagens e notas que o n8n manda. Linha vazia no .env vale o padrão:
        // sem nome, o grupo da IA perde o rótulo e as páginas dela sobem para o topo do menu.
        'ai_name' => trim((string) env('N8N_AI_NAME', '')) ?: 'IA',
        // Teto de segurança do histórico devolvido à IA; a conversa inteira cabe em condições normais.
        'history_max_messages' => (int) env('N8N_HISTORY_MAX_MESSAGES', 500),
        // Máximo de mensagens da IA por conversa; ao passar disso a conversa é entregue à equipe.
        'ai_message_limit' => (int) env('N8N_AI_MESSAGE_LIMIT', 30),
        // Webhook do n8n que dispara a resposta da IA no simulador e no botão "Fazer a IA responder" do Chat.
        // Vazio (ou o segredo da plataforma vazio) desliga os dois.
        'simulation_webhook_url' => env('N8N_SIMULATION_WEBHOOK_URL'),
        // Tempo limite, em segundos, do disparo ao n8n.
        'simulation_timeout' => (int) env('N8N_SIMULATION_TIMEOUT', 5),
        // Motivos de fechamento que a IA pode usar: chave da API => nome do motivo cadastrado.
        'closing_reasons' => [
            'price' => 'Preço',
            'disrespect' => 'Desrespeito',
            'no_reply' => 'Sem resposta',
            'other' => 'Outro',
        ],
    ],

    'ai' => [
        // Link das avaliações no Google que a IA envia ao lead.
        'google_reviews_url' => env('AI_GOOGLE_REVIEWS_URL'),
        // Texto do horário de atendimento que a IA informa ao lead.
        'business_hours' => env('AI_BUSINESS_HOURS') ?: 'em horário comercial',
        // Horas de silêncio do lead até a conversa ser encerrada por "Sem resposta".
        'silence_hours' => (int) env('AI_SILENCE_HOURS', 24),
        'timezone' => env('APP_DISPLAY_TIMEZONE', 'America/Sao_Paulo'),
        // Minutos de espera do lead sem resposta da IA até o aviso (ai:watch-replies, a cada minuto).
        'reply_alert_minutes' => (int) env('AI_REPLY_ALERT_MINUTES', 5),
        // Quem recebe o e-mail "A IA não respondeu", separados por vírgula. Vazio: só o sino.
        'reply_alert_emails' => env('AI_REPLY_ALERT_EMAILS'),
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
