<?php

use App\Support\EmailExtractor;

it('extracts one email and lowercases it', function () {
    expect(EmailExtractor::extract('meu email: Maria@Exemplo.com.'))->toBe(['maria@exemplo.com']);
});

it('strips surrounding punctuation', function () {
    expect(EmailExtractor::extract('(joao@exemplo.com)'))->toBe(['joao@exemplo.com'])
        ->and(EmailExtractor::extract('email:ana@exemplo.com,obrigada'))->toBe(['ana@exemplo.com']);
});

it('returns unique emails in order of appearance', function () {
    expect(EmailExtractor::extract('a@exemplo.com e b@exemplo.com; de novo A@exemplo.com'))
        ->toBe(['a@exemplo.com', 'b@exemplo.com']);
});

it('ignores the example domain and automatic senders', function () {
    expect(EmailExtractor::extract('reservas@example.com'))->toBe([])
        ->and(EmailExtractor::extract('noreply@loja.com.br'))->toBe([])
        ->and(EmailExtractor::extract('x@EXAMPLE.com'))->toBe([]);
});

it('honours the configured ignored domains', function () {
    config(['marketing.ignored_email_domains' => ['spam.com']]);

    expect(EmailExtractor::extract('a@spam.com b@exemplo.com'))->toBe(['b@exemplo.com']);
});

it('returns nothing when there is no email', function () {
    expect(EmailExtractor::extract('olá, quero um orçamento'))->toBe([]);
});

it('suggests a fix for likely typos', function () {
    expect(EmailExtractor::suspectedTypo('ana@gmial.com'))->toBe('ana@gmail.com')
        ->and(EmailExtractor::suspectedTypo('ana@gmail.con'))->toBe('ana@gmail.com')
        ->and(EmailExtractor::suspectedTypo('ana@exemplo.comm'))->toBe('ana@exemplo.com')
        ->and(EmailExtractor::suspectedTypo('ana@exemplo.combr'))->toBe('ana@exemplo.com.br');
});

it('never flags valid domains', function (string $domain) {
    expect(EmailExtractor::suspectedTypo("ana@{$domain}"))->toBeNull();
})->with([
    'hotmail.com.br', 'yahoo.com.br', 'outlook.com.br', 'bol.com.br', 'uol.com.br', 'terra.com.br',
    'gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com', 'exemplo.com.br',
]);

it('suggests a fix for more typo domains', function () {
    expect(EmailExtractor::suspectedTypo('ana@gmail.com.br'))->toBe('ana@gmail.com')
        ->and(EmailExtractor::suspectedTypo('ana@gmil.com'))->toBe('ana@gmail.com')
        ->and(EmailExtractor::suspectedTypo('ana@hotmal.com'))->toBe('ana@hotmail.com');
});

it('drops a sentence dot after a com.br address', function () {
    expect(EmailExtractor::extract('escreve pra ana@exemplo.com.br.'))->toBe(['ana@exemplo.com.br']);
});

it('tells whether an address is ignored', function () {
    expect(EmailExtractor::isIgnored('reservas@example.com'))->toBeTrue()
        ->and(EmailExtractor::isIgnored('NoReply@loja.com.br'))->toBeTrue()
        ->and(EmailExtractor::isIgnored('ana@exemplo.com'))->toBeFalse();
});

it('ignores only an invented domain by default', function () {
    expect(config('marketing.ignored_email_domains'))->toBe(['example.com']);
});
