<?php

use App\Services\Speech\AssistantUnavailableException;
use App\Services\Speech\EmptyTranscriptException;
use App\Services\Speech\FallbackSpeechToText;
use App\Services\Speech\GeminiSpeechToText;
use App\Services\Speech\OpenAiSpeechToText;
use App\Services\Speech\SpeechToText;
use App\Services\Speech\UnavailableSpeechToText;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakeSpeechToText;

it('binds the provider according to the configured keys', function (string $openAi, string $gemini, string $expected) {
    config(['services.openai.key' => $openAi, 'services.gemini.key' => $gemini]);

    expect(app(SpeechToText::class))->toBeInstanceOf($expected);
})->with([
    'none' => ['', '', UnavailableSpeechToText::class],
    'openai only' => ['sk-test', '', OpenAiSpeechToText::class],
    'gemini only' => ['', 'gm-test', GeminiSpeechToText::class],
    'both' => ['sk-test', 'gm-test', FallbackSpeechToText::class],
]);

it('uses gemini first and openai as the fallback when both keys exist', function () {
    config(['services.openai.key' => 'sk-test', 'services.gemini.key' => 'gm-test']);
    Http::fake([
        'generativelanguage.googleapis.com/*' => Http::response('', 500),
        'api.openai.com/*' => Http::response(['text' => 'da reserva OpenAI']),
    ]);

    expect(app(SpeechToText::class)->transcribe('OGGbytes', 'audio/ogg'))->toBe('da reserva OpenAI');
    Http::assertSentInOrder([
        fn (Request $request): bool => str_starts_with($request->url(), GeminiSpeechToText::ENDPOINT),
        fn (Request $request): bool => $request->url() === OpenAiSpeechToText::ENDPOINT,
    ]);
});

it('fails as unavailable without any key', function () {
    (new UnavailableSpeechToText)->transcribe('bytes', 'audio/ogg');
})->throws(AssistantUnavailableException::class);

it('transcribes with openai, sending the file and the bearer token', function () {
    Http::fake(['api.openai.com/v1/audio/transcriptions' => Http::response(['text' => ' Quero um transfer para Guarulhos. '])]);

    $text = (new OpenAiSpeechToText('sk-test', 'gpt-transcribe'))->transcribe('OGGbytes', 'audio/ogg');

    expect($text)->toBe('Quero um transfer para Guarulhos.');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer sk-test')
        && $request->isMultipart()
        && collect($request->data())->contains(fn (array $part): bool => ($part['name'] ?? null) === 'file' && ($part['filename'] ?? null) === 'audio.ogg')
        && collect($request->data())->contains(fn (array $part): bool => ($part['name'] ?? null) === 'model' && ($part['contents'] ?? null) === 'gpt-transcribe'));
});

it('reports an empty openai transcript as no speech', function () {
    Http::fake(['api.openai.com/*' => Http::response(['text' => ' ... '])]);

    (new OpenAiSpeechToText('sk-test', 'gpt-transcribe'))->transcribe('OGGbytes', 'audio/ogg');
})->throws(EmptyTranscriptException::class);

it('reports an openai failure as unavailable', function () {
    Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'overloaded']], 500)]);

    (new OpenAiSpeechToText('sk-test', 'gpt-transcribe'))->transcribe('OGGbytes', 'audio/ogg');
})->throws(AssistantUnavailableException::class);

it('transcribes with gemini, reading the text blocks of the interaction', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
        'steps' => [['content' => [['type' => 'text', 'text' => 'Quero um transfer '], ['type' => 'text', 'text' => 'para Guarulhos.']]]],
    ])]);

    $text = (new GeminiSpeechToText('gm-test', 'gemini-3.5-transcribe'))->transcribe('OGGbytes', 'audio/ogg');

    expect($text)->toBe('Quero um transfer para Guarulhos.');
    Http::assertSent(fn (Request $request): bool => $request->hasHeader('x-goog-api-key', 'gm-test')
        && $request['model'] === 'gemini-3.5-transcribe'
        && $request['input'][0]['data'] === base64_encode('OGGbytes')
        && $request['input'][0]['mime_type'] === 'audio/ogg');
});

it('reports gemini failures and empty transcripts', function () {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::sequence()
        ->push('', 429)
        ->push(['steps' => [['content' => [['type' => 'text', 'text' => '—']]]]])]);

    expect(fn () => (new GeminiSpeechToText('gm-test', 'm'))->transcribe('b', 'audio/ogg'))->toThrow(AssistantUnavailableException::class);
    expect(fn () => (new GeminiSpeechToText('gm-test', 'm'))->transcribe('b', 'audio/ogg'))->toThrow(EmptyTranscriptException::class);
});

it('falls back to the second provider only when the first is unavailable', function () {
    $primaryFails = new FallbackSpeechToText(FakeSpeechToText::failing(), $fallback = FakeSpeechToText::returning('da reserva'));
    expect($primaryFails->transcribe('b', 'audio/ogg'))->toBe('da reserva')
        ->and($fallback->received)->toHaveCount(1);

    $primaryEmpty = new FallbackSpeechToText(FakeSpeechToText::empty(), $untouched = FakeSpeechToText::returning('x'));
    expect(fn () => $primaryEmpty->transcribe('b', 'audio/ogg'))->toThrow(EmptyTranscriptException::class)
        ->and($untouched->received)->toBe([]);

    $bothFail = new FallbackSpeechToText(FakeSpeechToText::failing(), FakeSpeechToText::failing());
    expect(fn () => $bothFail->transcribe('b', 'audio/ogg'))->toThrow(AssistantUnavailableException::class);
});

it('reports an openai 200 without a text string as unavailable, so the fallback runs', function (array $body) {
    Http::fake(['api.openai.com/*' => Http::response($body)]);

    (new OpenAiSpeechToText('sk-test', 'gpt-transcribe'))->transcribe('OGGbytes', 'audio/ogg');
})->throws(AssistantUnavailableException::class)->with([
    'no text' => [['usage' => ['seconds' => 3]]],
    'text not a string' => [['text' => ['Oi']]],
]);

it('reports a gemini 200 without steps or text blocks as unavailable, so the fallback runs', function (array $body) {
    Http::fake(['generativelanguage.googleapis.com/*' => Http::response($body)]);

    (new GeminiSpeechToText('gm-test', 'm'))->transcribe('b', 'audio/ogg');
})->throws(AssistantUnavailableException::class)->with([
    'no steps' => [['id' => 'interaction-1']],
    'no text block' => [['steps' => [['content' => [['type' => 'thought', 'summary' => 'pensando']]]]]],
]);

it('keeps a present but empty transcript as no speech for both providers', function () {
    Http::fake([
        'api.openai.com/*' => Http::response(['text' => '']),
        'generativelanguage.googleapis.com/*' => Http::response(['steps' => [['content' => [['type' => 'text', 'text' => '']]]]]),
    ]);

    expect(fn () => (new OpenAiSpeechToText('sk-test', 'm'))->transcribe('b', 'audio/ogg'))->toThrow(EmptyTranscriptException::class)
        ->and(fn () => (new GeminiSpeechToText('gm-test', 'm'))->transcribe('b', 'audio/ogg'))->toThrow(EmptyTranscriptException::class);
});
