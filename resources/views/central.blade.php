<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { height: 100%; margin: 0; }
        body {
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            background: #f8fafc;
            color: #0f172a;
            font-family: ui-sans-serif, system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            text-align: center;
        }
        h1 { margin: 0 0 0.75rem; font-size: 2rem; font-weight: 700; letter-spacing: -0.02em; }
        p { margin: 0 auto; max-width: 28rem; font-size: 1rem; line-height: 1.6; color: #475569; }
    </style>
</head>
<body>
    <main>
        <h1>{{ config('app.name') }}</h1>
        <p>Atendimento ao cliente pelo WhatsApp. Cada empresa entra pelo seu próprio endereço.</p>
    </main>
</body>
</html>
