<?php

declare(strict_types=1);

namespace Zithera\SocialiteZithera\Provider;

use GuzzleHttp\RequestOptions;
use Illuminate\Support\Arr;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\ProviderInterface;
use Laravel\Socialite\Two\User;

/**
 * Custom Socialite provider for Zithera SSO (auth.zithera.com.au).
 *
 * - Authorization Code with PKCE (S256)
 * - Userinfo via /oidc/userinfo
 * - id_token captured from the token response and stashed on the user for
 *   later RP-initiated logout
 */
class ZitheraProvider extends AbstractProvider implements ProviderInterface
{
    /**
     * @var list<string>
     */
    protected $scopes = ['openid', 'profile', 'email', 'apps'];

    protected $scopeSeparator = ' ';

    protected $usesPKCE = true;

    protected function baseUrl(): string
    {
        $base = (string) config('zithera-sso.base_url');

        return rtrim($base, '/');
    }

    /**
     * @param  string  $state
     */
    #[\Override]
    protected function getAuthUrl($state): string
    {
        return $this->buildAuthUrlFromBase($this->baseUrl().'/oauth/authorize', $state);
    }

    #[\Override]
    protected function getTokenUrl(): string
    {
        return $this->baseUrl().'/oauth/token';
    }

    /**
     * @param  string  $token
     * @return array<string, mixed>
     */
    #[\Override]
    protected function getUserByToken($token): array
    {
        $response = $this->getHttpClient()->get($this->baseUrl().'/oidc/userinfo', [
            RequestOptions::HEADERS => [
                'Authorization' => 'Bearer '.$token,
                'Accept' => 'application/json',
            ],
        ]);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $response->getBody(), true) ?: [];

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $user
     */
    #[\Override]
    protected function mapUserToObject(array $user): User
    {
        $name = trim(((string) Arr::get($user, 'firstname', '')).' '.(string) Arr::get($user, 'lastname', ''));

        return (new User)->setRaw($user)->map([
            'id' => (string) Arr::get($user, 'sub', ''),
            'nickname' => null,
            'name' => $name === '' ? null : $name,
            'firstname' => Arr::get($user, 'firstname'),
            'lastname' => Arr::get($user, 'lastname'),
            'email' => Arr::get($user, 'email'),
            'email_verified' => Arr::get($user, 'email_verified'),
            'apps' => Arr::get($user, 'apps', []),
            'avatar' => null,
        ]);
    }

    /**
     * @param  string  $code
     * @return array<string, mixed>
     */
    #[\Override]
    public function getAccessTokenResponse($code): array
    {
        $response = $this->getHttpClient()->post($this->getTokenUrl(), [
            RequestOptions::HEADERS => ['Accept' => 'application/json'],
            RequestOptions::FORM_PARAMS => $this->getTokenFields($code),
        ]);

        /** @var array<string, mixed> $payload */
        $payload = json_decode((string) $response->getBody(), true) ?: [];

        return $payload;
    }

    /**
     * Stash the id_token alongside access/refresh tokens on the User. Socialite's
     * default `userInstance` discards anything it doesn't recognise.
     *
     * @param  array<string, mixed>  $response
     * @param  array<string, mixed>  $user
     */
    #[\Override]
    protected function userInstance(array $response, array $user): User
    {
        $instance = parent::userInstance($response, $user);

        if (isset($response['id_token']) && is_string($response['id_token'])) {
            $raw = $instance->getRaw();
            $raw['id_token'] = $response['id_token'];
            $instance->setRaw($raw);
        }

        return $instance;
    }
}
