# socialite-zithera

Laravel Socialite driver and host-side helpers for **Sign in with Zithera** —
the OpenID Connect identity provider at `auth.zithera.com.au`.

```mermaid
sequenceDiagram
    actor User
    participant App as Your Laravel app
    participant Zithera as auth.zithera.com.au

    User->>App: Click "Sign in with Zithera"
    App->>Zithera: GET /oauth/authorize (PKCE S256)
    Zithera->>User: Login + consent
    User->>Zithera: Approve
    Zithera->>App: 302 /sso/callback?code=...
    App->>Zithera: POST /oauth/token (code + verifier)
    Zithera-->>App: access_token + id_token
    App->>Zithera: GET /oidc/userinfo (Bearer)
    Zithera-->>App: { sub, firstname, email, apps, ... }
    App->>App: resolveUser() — link or auto-create
    App->>User: Logged in, redirect to /dashboard
```

## Install

```bash
composer require zithera/socialite-zithera
php artisan vendor:publish --tag=zithera-sso-config
php artisan vendor:publish --tag=zithera-sso-migrations
php artisan migrate
```

The published migration adds `sso_id` (unique, nullable) and `sso_synced_at` to
your existing `users` table.

## Register an OAuth client

In the Zithera SSO admin panel (`https://auth.zithera.com.au/admin/clients`):

1. Click **Register client**
2. Set redirect URI to `https://<your-app>.zithera.com.au/sso/callback`
3. Pick the matching app slug (`planaji`, `nodevator`, etc.)
4. Copy the `client_id` and **plaintext `client_secret`** that's shown once on
   creation — they go straight into your env

## Configure

```env
ZITHERA_SSO_BASE_URL=https://auth.zithera.com.au
ZITHERA_SSO_CLIENT_ID=...
ZITHERA_SSO_CLIENT_SECRET=...
ZITHERA_SSO_REDIRECT_URI=https://<your-app>.zithera.com.au/sso/callback
ZITHERA_SSO_APP_SLUG=nodevator
```

Add a Socialite block in `config/services.php`:

```php
'zithera' => [
    'client_id' => env('ZITHERA_SSO_CLIENT_ID'),
    'client_secret' => env('ZITHERA_SSO_CLIENT_SECRET'),
    'redirect' => env('ZITHERA_SSO_REDIRECT_URI'),
],
```

## Wire up

```php
// routes/web.php
use App\Http\Controllers\Auth\SsoController;

Route::get('/sso/redirect',  [SsoController::class, 'redirect'])->name('sso.redirect');
Route::get('/sso/callback',  [SsoController::class, 'callback'])->name('sso.callback');
Route::post('/sso/logout',   [SsoController::class, 'logout'])->name('sso.logout');
```

```php
// app/Http/Controllers/Auth/SsoController.php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Zithera\SocialiteZithera\Concerns\HandlesZitheraSso;

class SsoController extends Controller
{
    use HandlesZitheraSso;

    protected function ssoRedirectAfterLogin(): string
    {
        return '/dashboard';
    }
}
```

## Add the login button

Inertia React example:

```tsx
import { Link } from '@inertiajs/react';

<form method="get" action="/sso/redirect">
    <button type="submit" className="w-full rounded-md bg-zithera-teal px-4 py-2 text-white">
        Sign in with Zithera
    </button>
</form>

<div className="my-4 flex items-center gap-2 text-xs text-muted-foreground">
    <span className="h-px flex-1 bg-border" />
    or sign in with email
    <span className="h-px flex-1 bg-border" />
</div>
```

## Customising

Override any of the protected hooks on your controller:

```php
protected function resolveUser(\Laravel\Socialite\Two\User $ssoUser): \Illuminate\Database\Eloquent\Model
{
    $user = parent::resolveUser($ssoUser);

    // Per-tenant assignment, role mapping, audit logging, etc.
    foreach ($ssoUser->user['apps'] ?? [] as $app) {
        if ($app['slug'] === config('zithera-sso.app_slug')) {
            $user->forceFill(['role' => $app['role']])->save();
        }
    }

    return $user;
}
```

## Auto-create vs strict provisioning

By default, an unknown user is created locally on first SSO login. Set
`ZITHERA_SSO_AUTO_CREATE=false` to restrict access to pre-provisioned users —
unknown identities throw `ZitheraSsoUnknownUserException`, which you can catch
in your exception handler.

## Logout

The trait's `logout()` method:

1. Clears the local session
2. Builds an RP-initiated logout URL with `id_token_hint` (captured on the
   previous SSO login) and `post_logout_redirect_uri`
3. Redirects to `https://auth.zithera.com.au/oidc/logout`, which kills the
   Zithera session and bounces back to your `post_logout_redirect_uri` if it
   matches one of the client's registered redirect URIs

## Testing

```bash
composer test            # Pest
composer stan            # PHPStan level 8
composer type-coverage   # ≥ 90%
```
