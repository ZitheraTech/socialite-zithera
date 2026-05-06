<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Zithera SSO base URL
    |--------------------------------------------------------------------------
    |
    | The auth.zithera.com.au origin (or your local/staging override).
    | Discovery, JWKS, userinfo, and logout endpoints are derived from this.
    |
    */
    'base_url' => env('ZITHERA_SSO_BASE_URL', 'https://auth.zithera.com.au'),

    /*
    |--------------------------------------------------------------------------
    | OAuth client registration
    |--------------------------------------------------------------------------
    |
    | Mirrored under services.zithera.* via the SDK so Socialite picks them up.
    |
    */
    'client_id' => env('ZITHERA_SSO_CLIENT_ID'),
    'client_secret' => env('ZITHERA_SSO_CLIENT_SECRET'),
    'redirect' => env('ZITHERA_SSO_REDIRECT_URI'),

    /*
    |--------------------------------------------------------------------------
    | App slug (informational)
    |--------------------------------------------------------------------------
    |
    | The slug registered with the Zithera SSO admin panel for this client.
    | Currently informational; the IdP emits an `apps` claim, which the host
    | can filter by this slug to decide what role(s) the user has on this app.
    |
    */
    'app_slug' => env('ZITHERA_SSO_APP_SLUG'),

    /*
    |--------------------------------------------------------------------------
    | Default scopes
    |--------------------------------------------------------------------------
    */
    'scopes' => ['openid', 'profile', 'email', 'apps'],

    /*
    |--------------------------------------------------------------------------
    | User auto-creation
    |--------------------------------------------------------------------------
    |
    | When true (default) the trait creates a local user on first SSO login if
    | the email isn't already in the host app's users table. Set to false to
    | restrict SSO to pre-provisioned users.
    |
    */
    'auto_create_users' => env('ZITHERA_SSO_AUTO_CREATE', true),

];
