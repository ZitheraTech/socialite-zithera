<?php

declare(strict_types=1);

namespace Zithera\SocialiteZithera\Concerns;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Zithera\SocialiteZithera\Exceptions\ZitheraSsoUnknownUserException;

/**
 * Drop-in trait for the host app's SSO controller.
 *
 *     use App\Models\User;
 *     use Zithera\SocialiteZithera\Concerns\HandlesZitheraSso;
 *
 *     class SsoController
 *     {
 *         use HandlesZitheraSso;
 *
 *         protected function userModel(): string { return User::class; }
 *     }
 */
trait HandlesZitheraSso
{
    public function redirect(): RedirectResponse
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver('zithera');

        $response = $driver
            ->scopes((array) config('zithera-sso.scopes', ['openid', 'profile', 'email', 'apps']))
            ->redirect();

        assert($response instanceof RedirectResponse);

        return $response;
    }

    public function callback(Request $request): RedirectResponse
    {
        /** @var SocialiteUser $ssoUser */
        $ssoUser = Socialite::driver('zithera')->user();

        $user = $this->resolveUser($ssoUser);

        if ($idToken = $ssoUser->getRaw()['id_token'] ?? null) {
            $request->session()->put('zithera_sso.id_token', $idToken);
        }

        if ($user instanceof Authenticatable) {
            Auth::login($user, remember: true);
        }

        return redirect()->intended($this->ssoRedirectAfterLogin());
    }

    public function logout(Request $request): RedirectResponse
    {
        $hint = (string) $request->session()->pull('zithera_sso.id_token', '');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $base = rtrim((string) config('zithera-sso.base_url'), '/');
        $redirect = $this->ssoPostLogoutRedirectUri($request);

        $params = array_filter([
            'id_token_hint' => $hint !== '' ? $hint : null,
            'post_logout_redirect_uri' => $redirect,
        ]);

        return redirect()->away($base.'/oidc/logout'.($params === [] ? '' : '?'.http_build_query($params)));
    }

    protected function resolveUser(SocialiteUser $ssoUser): Model
    {
        $modelClass = $this->userModel();

        $byId = $modelClass::query()
            ->where('sso_id', (string) $ssoUser->getId())
            ->first();

        if ($byId instanceof Model) {
            $byId->forceFill(['sso_synced_at' => now()])->save();

            return $byId;
        }

        $email = (string) ($ssoUser->getEmail() ?? '');

        if ($email !== '') {
            $byEmail = $modelClass::query()->where('email', $email)->first();

            if ($byEmail instanceof Model) {
                $byEmail->forceFill([
                    'sso_id' => (string) $ssoUser->getId(),
                    'sso_synced_at' => now(),
                ])->save();

                return $byEmail;
            }
        }

        if (! (bool) config('zithera-sso.auto_create_users', true)) {
            throw new ZitheraSsoUnknownUserException(
                'No local user matches the Zithera identity (sub='.$ssoUser->getId().', email='.$email.') and auto_create_users is disabled.'
            );
        }

        return $this->createLocalUser($ssoUser);
    }

    protected function createLocalUser(SocialiteUser $ssoUser): Model
    {
        $modelClass = $this->userModel();

        /** @var array<string, mixed> $raw */
        $raw = $ssoUser->getRaw();

        $attributes = [
            'sso_id' => (string) $ssoUser->getId(),
            'sso_synced_at' => now(),
            'email' => $ssoUser->getEmail(),
            'password' => bcrypt(Str::random(64)),
        ];

        if (Schema::hasColumn((new $modelClass)->getTable(), 'firstname')) {
            $attributes['firstname'] = $raw['firstname'] ?? '';
            $attributes['lastname'] = $raw['lastname'] ?? '';
        } else {
            $attributes['name'] = $ssoUser->getName() ?? trim(($raw['firstname'] ?? '').' '.($raw['lastname'] ?? ''));
        }

        if (Schema::hasColumn((new $modelClass)->getTable(), 'email_verified_at')) {
            $attributes['email_verified_at'] = ($raw['email_verified'] ?? false) ? now() : null;
        }

        return $modelClass::query()->create($attributes);
    }

    /**
     * @return class-string<Model>
     */
    protected function userModel(): string
    {
        /** @var class-string<Model> $class */
        $class = config('auth.providers.users.model', \App\Models\User::class);

        return $class;
    }

    protected function ssoRedirectAfterLogin(): string
    {
        return '/dashboard';
    }

    protected function ssoPostLogoutRedirectUri(Request $request): ?string
    {
        return $request->getSchemeAndHttpHost().'/';
    }
}
