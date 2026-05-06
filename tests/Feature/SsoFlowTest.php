<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Zithera\SocialiteZithera\Concerns\HandlesZitheraSso;
use Zithera\SocialiteZithera\Exceptions\ZitheraSsoUnknownUserException;

class TestSsoUser extends Authenticatable
{
    protected $table = 'users';
    protected $guarded = [];
}

class TestSsoController
{
    use HandlesZitheraSso;

    /**
     * @return class-string<Model>
     */
    protected function userModel(): string
    {
        return TestSsoUser::class;
    }
}

/**
 * @param  array<string, mixed>  $overrides
 */
function ssoUser(array $overrides = []): SocialiteUser
{
    $user = new SocialiteUser;
    $user->id = $overrides['id'] ?? 'sub-42';
    $user->email = $overrides['email'] ?? 'ada@example.com';
    $user->name = $overrides['name'] ?? 'Ada Lovelace';
    $user->setRaw(array_merge([
        'sub' => $overrides['id'] ?? 'sub-42',
        'firstname' => 'Ada',
        'lastname' => 'Lovelace',
        'email' => $overrides['email'] ?? 'ada@example.com',
        'email_verified' => true,
        'id_token' => 'fake.id.token',
    ], $overrides['raw'] ?? []));

    return $user;
}

beforeEach(function (): void {
    config()->set('auth.providers.users.model', TestSsoUser::class);
});

test('an existing user matched by sso_id has sso_synced_at refreshed', function (): void {
    TestSsoUser::query()->create([
        'sso_id' => 'sub-42',
        'firstname' => 'Ada',
        'lastname' => 'Lovelace',
        'email' => 'ada@example.com',
        'password' => bcrypt('x'),
    ]);

    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn(ssoUser());
    Socialite::shouldReceive('driver')->with('zithera')->andReturn($driver);

    $request = Request::create('/sso/callback');
    $request->setLaravelSession(app('session.store'));
    (new TestSsoController)->callback($request);

    $user = TestSsoUser::query()->where('email', 'ada@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->sso_synced_at)->not->toBeNull();
});

test('a user matched by email has their sso_id linked', function (): void {
    TestSsoUser::query()->create([
        'firstname' => 'Ada',
        'lastname' => 'Lovelace',
        'email' => 'ada@example.com',
        'password' => bcrypt('x'),
    ]);

    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn(ssoUser());
    Socialite::shouldReceive('driver')->with('zithera')->andReturn($driver);

    $request = Request::create('/sso/callback');
    $request->setLaravelSession(app('session.store'));
    (new TestSsoController)->callback($request);

    $user = TestSsoUser::query()->where('email', 'ada@example.com')->first();
    expect($user->sso_id)->toBe('sub-42');
});

test('with auto_create_users true, a brand new user is created on first SSO login', function (): void {
    config()->set('zithera-sso.auto_create_users', true);

    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn(ssoUser([
        'id' => 'sub-99',
        'email' => 'new@example.com',
    ]));
    Socialite::shouldReceive('driver')->with('zithera')->andReturn($driver);

    $request = Request::create('/sso/callback');
    $request->setLaravelSession(app('session.store'));
    (new TestSsoController)->callback($request);

    $user = TestSsoUser::query()->where('email', 'new@example.com')->first();
    expect($user)->not->toBeNull()
        ->and($user->sso_id)->toBe('sub-99');
});

test('with auto_create_users false, an unknown user throws', function (): void {
    config()->set('zithera-sso.auto_create_users', false);

    $driver = Mockery::mock();
    $driver->shouldReceive('user')->andReturn(ssoUser([
        'id' => 'sub-deny',
        'email' => 'deny@example.com',
    ]));
    Socialite::shouldReceive('driver')->with('zithera')->andReturn($driver);

    $request = Request::create('/sso/callback');
    $request->setLaravelSession(app('session.store'));
    expect(fn () => (new TestSsoController)->callback($request))
        ->toThrow(ZitheraSsoUnknownUserException::class);
});

test('logout redirects to the IdP /oidc/logout endpoint with id_token_hint', function (): void {
    $request = Request::create('/sso/logout');
    $request->setLaravelSession(app('session.store'));
    $request->session()->put('zithera_sso.id_token', 'stored.id.token');

    $response = (new TestSsoController)->logout($request);

    expect($response->getTargetUrl())
        ->toContain('https://auth.zithera.test/oidc/logout?')
        ->and($response->getTargetUrl())->toContain('id_token_hint=stored.id.token')
        ->and($response->getTargetUrl())->toContain('post_logout_redirect_uri=');
});
