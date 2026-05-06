<?php

declare(strict_types=1);

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Zithera\SocialiteZithera\Provider\ZitheraProvider;

test('the auth url targets the configured base + /oauth/authorize', function (): void {
    $request = Request::create('/');
    $request->setLaravelSession(app('session.store'));

    /** @var ZitheraProvider $provider */
    $provider = Socialite::driver('zithera');
    $provider->setRequest($request);

    $url = $provider->redirect()->getTargetUrl();

    expect($url)->toStartWith('https://auth.zithera.test/oauth/authorize?')
        ->and($url)->toContain('client_id=test-client-id')
        ->and($url)->toContain('code_challenge=')
        ->and($url)->toContain('code_challenge_method=S256')
        ->and($url)->toContain('scope=openid+profile+email+apps');
});

test('userByToken hits the userinfo endpoint with a Bearer header and maps claims', function (): void {
    $history = [];
    $mock = new MockHandler([
        new Response(200, [], json_encode([
            'sub' => '42',
            'firstname' => 'Ada',
            'lastname' => 'Lovelace',
            'email' => 'ada@example.com',
            'email_verified' => true,
            'apps' => [['slug' => 'planaji', 'role' => 'caseworker']],
        ])),
    ]);
    $stack = HandlerStack::create($mock);
    $stack->push(Middleware::history($history));
    $client = new Client(['handler' => $stack]);

    $request = Request::create('/');
    $request->setLaravelSession(app('session.store'));

    /** @var ZitheraProvider $provider */
    $provider = Socialite::driver('zithera');
    $provider->setRequest($request)->setHttpClient($client);

    $user = $provider->userFromToken('access-token-xyz');

    expect($user->getId())->toBe('42')
        ->and($user->getEmail())->toBe('ada@example.com')
        ->and($user->getName())->toBe('Ada Lovelace')
        ->and($user->getRaw()['firstname'])->toBe('Ada')
        ->and($user->getRaw()['apps'])->toBe([['slug' => 'planaji', 'role' => 'caseworker']]);

    expect($history)->toHaveCount(1);
    $sent = $history[0]['request'];
    expect($sent->getUri()->__toString())->toBe('https://auth.zithera.test/oidc/userinfo')
        ->and($sent->getHeaderLine('Authorization'))->toBe('Bearer access-token-xyz');
});
