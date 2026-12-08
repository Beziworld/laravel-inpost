<?php

declare(strict_types=1);

namespace Beziworld\InPost;

use Beziworld\InPost\Console\PingCommand;
use Composer\InstalledVersions;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

/**
 * Registers the InPost client, the webhook route, the console command and
 * the "about" section.
 */
final class InPostServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/inpost.php', 'inpost');

        $this->app->singleton(InPostConfig::class, static function (Application $app): InPostConfig {
            /** @var array<string, mixed> $config */
            $config = $app->make(Config::class)->get('inpost', []);

            return InPostConfig::fromArray($config);
        });

        $this->app->singleton(InPostClient::class, static function (Application $app): InPostClient {
            $config = $app->make(InPostConfig::class);

            $logger = $config->logChannel === null ? null : $app->make('log')->channel($config->logChannel);

            return new InPostClient(
                $app->make(HttpFactory::class),
                $config,
                $logger instanceof LoggerInterface ? $logger : null,
            );
        });
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__ . '/../config/inpost.php' => $this->app->configPath('inpost.php')], 'inpost-config');
            $this->commands([PingCommand::class]);
            $this->registerAboutSection();
        }

        if ((bool) $this->app->make(Config::class)->get('inpost.webhooks.enabled', true)) {
            $this->loadRoutesFrom(__DIR__ . '/../routes/inpost.php');
        }
    }

    /**
     * Adds an "InPost" section to "php artisan about" without revealing any credential.
     */
    private function registerAboutSection(): void
    {
        if (! class_exists(AboutCommand::class)) {
            return;
        }

        AboutCommand::add('InPost', function (): array {
            $config = $this->app->make(Config::class);
            $configured = static fn(string $key): bool => (is_string($value = $config->get($key)) && trim($value) !== '') || is_int($value);

            return [
                'Version' => InstalledVersions::isInstalled('beziworld/laravel-inpost')
                    ? (string) InstalledVersions::getPrettyVersion('beziworld/laravel-inpost')
                    : 'unknown',
                'Environment' => (bool) $config->get('inpost.sandbox', true) ? 'sandbox' : 'production',
                'Credentials' => $configured('inpost.token') && $configured('inpost.organization_id')
                    ? '<fg=green;options=bold>CONFIGURED</>'
                    : '<fg=yellow;options=bold>MISSING</>',
                'Webhooks' => (bool) $config->get('inpost.webhooks.enabled', true)
                    ? '/' . ltrim((string) $config->get('inpost.webhooks.path', 'inpost/webhook'), '/')
                    : 'disabled',
                'Log channel' => is_string($channel = $config->get('inpost.log.channel')) && $channel !== '' ? $channel : 'none',
            ];
        });
    }
}
