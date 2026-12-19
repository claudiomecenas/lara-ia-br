<?php

$list = static fn (string $value): array => array_values(array_filter(array_map(
    static fn (string $item): string => mb_strtolower(trim($item)),
    explode(',', $value),
), static fn (string $item): bool => $item !== ''));

return [

    /*
    | Domains whose addresses are never harvested from client messages (the company's own
    | and test domains). Exact match, case-insensitive. Extra domains come from the .env,
    | separated by commas; when filled, it replaces this list (empty keeps it).
    */
    'ignored_email_domains' => $list(
        (string) env('MARKETING_IGNORED_EMAIL_DOMAINS') ?: 'seutransfer.com.br,laratransfer.com.br,apptransfer.com.br,example.com',
    ),

    // Automatic senders: the part before the @ is enough to discard the address.
    'ignored_local_parts' => ['noreply', 'no-reply', 'nao-responda', 'naoresponda', 'mailer-daemon'],

    // Misspelled domain => the right one. Real domains (hotmail.com.br, yahoo.com.br...) never appear here.
    'typo_domains' => [
        'gmial.com' => 'gmail.com',
        'gmai.com' => 'gmail.com',
        'gmal.com' => 'gmail.com',
        'gmail.co' => 'gmail.com',
        'gmail.com.br' => 'gmail.com',
        'gmil.com' => 'gmail.com',
        'hotmal.com' => 'hotmail.com',
        'gamil.com' => 'gmail.com',
        'gnail.com' => 'gmail.com',
        'gmeil.com' => 'gmail.com',
        'hotmial.com' => 'hotmail.com',
        'hotmai.com' => 'hotmail.com',
        'hotmil.com' => 'hotmail.com',
        'hormail.com' => 'hotmail.com',
        'hotmail.co' => 'hotmail.com',
        'outlok.com' => 'outlook.com',
        'outloook.com' => 'outlook.com',
        'outlook.co' => 'outlook.com',
        'yaho.com' => 'yahoo.com',
        'yahooo.com' => 'yahoo.com',
        'yahoo.co' => 'yahoo.com',
        'yaho.com.br' => 'yahoo.com.br',
        'yahooo.com.br' => 'yahoo.com.br',
        'hotmial.com.br' => 'hotmail.com.br',
        'hotmai.com.br' => 'hotmail.com.br',
        'outlok.com.br' => 'outlook.com.br',
        'uo.com.br' => 'uol.com.br',
        'ul.com.br' => 'uol.com.br',
        'bo.com.br' => 'bol.com.br',
        'tera.com.br' => 'terra.com.br',
        'terar.com.br' => 'terra.com.br',
    ],

];
