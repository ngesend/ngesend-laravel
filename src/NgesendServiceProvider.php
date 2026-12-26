<?php

declare(strict_types=1);

namespace Ngesend\Laravel;

use Illuminate\Contracts\Container\Container;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\ServiceProvider;
use Ngesend\Laravel\Exceptions\ApiKeyIsMissing;
use Ngesend\Laravel\Transport\NgesendTransportFactory;
use Ngesend\Ngesend;

final class NgesendServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/ngesend.php', 'ngesend');

        $this->app->singleton(Ngesend::class, static function (Container $app): Ngesend {
            /** @var \Illuminate\Contracts\Config\Repository $config */
            $config = $app->make('config');

            $apiKey = $config->get('ngesend.api_key')
                ?? $config->get('services.ngesend.key')
                ?? $config->get('services.ngesend.api_key');

            if (!is_string($apiKey) || trim($apiKey) === '') {
                throw ApiKeyIsMissing::create();
            }

            $baseUrl = $config->get('ngesend.base_url')
                ?? $config->get('services.ngesend.base_url');
            $timeout = $config->get('ngesend.timeout');

            $options = [];
            if (is_string($baseUrl) && trim($baseUrl) !== '') {
                $options['baseUrl'] = trim($baseUrl);
            }
            if (is_numeric($timeout) && (float) $timeout > 0) {
                $options['timeout'] = (float) $timeout;
            }

            return Ngesend::client(trim($apiKey), $options);
        });

        $this->app->alias(Ngesend::class, 'ngesend');
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__ . '/../config/ngesend.php' => $this->app->configPath('ngesend.php'),
            ], 'ngesend-config');
        }

        $registerDriver = function (MailManager $manager): void {
            $manager->extend('ngesend', function (array $config = []): mixed {
                /** @var \Illuminate\Contracts\Config\Repository $appConfig */
                $appConfig = $this->app->make('config');
                $defaultKey = $appConfig->get('ngesend.api_key')
                    ?? $appConfig->get('services.ngesend.key')
                    ?? $appConfig->get('services.ngesend.api_key');

                $factory = new NgesendTransportFactory(
                    $this->app->make(Ngesend::class),
                    is_string($defaultKey) && trim($defaultKey) !== '' ? trim($defaultKey) : null
                );
                return $factory->make($config);
            });
        };

        if ($this->app->resolved('mail.manager')) {
            /** @var MailManager $mailManager */
            $mailManager = $this->app->make('mail.manager');
            $registerDriver($mailManager);
        } else {
            $this->app->afterResolving('mail.manager', static function (mixed $manager) use ($registerDriver): void {
                if ($manager instanceof MailManager) {
                    $registerDriver($manager);
                }
            });
        }
    }
}
