<?php

it('calls the AI "IA" when the installation sets no name', function () {
    $name = 'N8N_AI_NAME';
    $saved = ['env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null, 'process' => getenv($name)];
    unset($_ENV[$name], $_SERVER[$name]);
    putenv($name);

    try {
        $services = require config_path('services.php');
    } finally {
        if ($saved['env'] !== null) {
            $_ENV[$name] = $saved['env'];
        }
        if ($saved['server'] !== null) {
            $_SERVER[$name] = $saved['server'];
        }
        if ($saved['process'] !== false) {
            putenv("{$name}={$saved['process']}");
        }
    }

    expect($services['n8n']['ai_name'])->toBe('IA');
});
