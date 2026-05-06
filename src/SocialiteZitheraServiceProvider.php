<?php

declare(strict_types=1);

namespace Zithera\SocialiteZithera;

use Illuminate\Support\ServiceProvider;
use Laravel\Socialite\Contracts\Factory as SocialiteFactory;
use Laravel\Socialite\SocialiteManager;
use Zithera\SocialiteZithera\Provider\ZitheraProvider;

class SocialiteZitheraServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/zithera-sso.php', 'zithera-sso');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__.'/../config/zithera-sso.php' => config_path('zithera-sso.php'),
        ], 'zithera-sso-config');

        $this->publishes([
            __DIR__.'/../database/migrations/2026_01_01_000000_add_sso_columns_to_users_table.php' =>
                database_path('migrations/2026_01_01_000000_add_sso_columns_to_users_table.php'),
        ], 'zithera-sso-migrations');

        $this->app->afterResolving(SocialiteFactory::class, function (SocialiteFactory $socialite): void {
            assert($socialite instanceof SocialiteManager);

            $socialite->extend('zithera', function () use ($socialite): ZitheraProvider {
                /** @var array{client_id: string, client_secret: string, redirect: string} $config */
                $config = (array) config('services.zithera', []);

                /** @var ZitheraProvider $provider */
                $provider = $socialite->buildProvider(ZitheraProvider::class, $config);

                return $provider;
            });
        });
    }
}
