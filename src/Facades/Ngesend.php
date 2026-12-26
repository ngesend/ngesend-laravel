<?php

declare(strict_types=1);

namespace Ngesend\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Ngesend\Ngesend as NgesendClient;
use Ngesend\Resources\ApiKeys;
use Ngesend\Resources\Batch;
use Ngesend\Resources\Domains;
use Ngesend\Resources\Emails;
use Ngesend\Resources\Templates;
use Ngesend\Resources\WebhooksResource;

/**
 * @method static Emails emails()
 * @method static Batch batch()
 * @method static Domains domains()
 * @method static ApiKeys apiKeys()
 * @method static WebhooksResource webhooks()
 * @method static Templates templates()
 * @method static array<string, mixed> request(string $method, string $path, ?array $body = null, array $options = [])
 *
 * @see \Ngesend\Ngesend
 */
final class Ngesend extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return NgesendClient::class;
    }
}
