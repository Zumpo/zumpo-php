<?php

declare(strict_types=1);

namespace Zumpo\Laravel;

use Illuminate\Support\ServiceProvider;
use Zumpo\ZumpoClient;

/**
 * Optional zero-coupling Laravel ServiceProvider registered via Composer package auto-discovery.
 */
final class ZumpoServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/zumpo.php', 'zumpo');

        $this->app->singleton(ZumpoClient::class, static function ($app): ZumpoClient {
            /** @var array<string, mixed> $config */
            $config = (array) $app['config']->get('zumpo', []);

            return new ZumpoClient(
                apiKey: (string) ($config['api_key'] ?? ''),
                baseUrl: (string) ($config['base_url'] ?? ZumpoClient::DEFAULT_BASE_URL),
                timeoutMs: (int) ($config['timeout_ms'] ?? ZumpoClient::DEFAULT_TIMEOUT_MS),
                maxRetries: (int) ($config['max_retries'] ?? ZumpoClient::DEFAULT_MAX_RETRIES),
            );
        });

        $this->app->alias(ZumpoClient::class, 'zumpo');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $configPath = function_exists('config_path')
                ? config_path('zumpo.php')
                : $this->app->basePath('config/zumpo.php');

            $this->publishes([
                __DIR__ . '/../../config/zumpo.php' => $configPath,
            ], 'zumpo-config');
        }
    }
}
