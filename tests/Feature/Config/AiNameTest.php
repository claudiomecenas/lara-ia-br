<?php

it('calls the AI "IA" when the installation sets no name', function (?string $value) {
    $name = 'N8N_AI_NAME';
    $saved = ['env' => $_ENV[$name] ?? null, 'server' => $_SERVER[$name] ?? null, 'process' => getenv($name)];
    unset($_ENV[$name], $_SERVER[$name]);
    putenv($name);

    // An empty line in the .env (N8N_AI_NAME=) must not leave the AI without a name: the menu group
    // would lose its label and its pages would jump to the top of the menu.
    if ($value !== null) {
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
        putenv("{$name}={$value}");
    }

    try {
        $services = require config_path('services.php');
    } finally {
        unset($_ENV[$name], $_SERVER[$name]);
        putenv($name);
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
})->with(['no line' => [null], 'empty line' => [''], 'only spaces' => ['  ']]);
