<?php

use App\Http\Middleware\EnsureCentral;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

test('with no company started the request goes on', function () {
    tenancy()->end();

    $response = app(EnsureCentral::class)->handle(Request::create('/'), fn (): Response => new Response('seguiu'));

    expect($response->getContent())->toBe('seguiu');
});

test('with a company started the answer is 404 and nothing after it runs', function () {
    $wentOn = false;

    $handle = fn () => app(EnsureCentral::class)->handle(Request::create('/'), function () use (&$wentOn): Response {
        $wentOn = true;

        return new Response;
    });

    expect(tenancy()->initialized)->toBeTrue()
        ->and($handle)->toThrow(NotFoundHttpException::class)
        ->and($wentOn)->toBeFalse();
});

test('the alias of the middleware is central', function () {
    expect(app('router')->getMiddleware())->toHaveKey('central', EnsureCentral::class);
});
