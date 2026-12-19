<?php

use Illuminate\Support\Arr;

dataset('framework language files', ['auth', 'pagination', 'passwords', 'validation']);

test('every framework message has a portuguese translation', function (string $file) {
    $english = Arr::except(require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php"), ['custom', 'attributes']);

    foreach (Arr::dot($english) as $key => $message) {
        $translated = trans("{$file}.{$key}", [], 'pt_BR');

        expect($translated)
            ->not->toBe("{$file}.{$key}", "missing pt_BR {$file}.{$key}")
            ->not->toBe($message, "untranslated pt_BR {$file}.{$key}");
    }
})->with('framework language files');

test('password reset status messages are in portuguese', function () {
    expect(trans('passwords.sent', [], 'pt_BR'))->toBe('Enviamos o link de redefinição de senha para o seu e-mail.');
});
