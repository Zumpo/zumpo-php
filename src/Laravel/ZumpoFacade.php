<?php

declare(strict_types=1);

namespace Zumpo\Laravel;

use Illuminate\Support\Facades\Facade;
use Zumpo\Resources\Accounts;
use Zumpo\Resources\Ads;
use Zumpo\Resources\Events;
use Zumpo\Resources\Inbox;
use Zumpo\Resources\Media;
use Zumpo\Resources\Posts;
use Zumpo\Resources\Profiles;
use Zumpo\Resources\WebhookEndpoints;
use Zumpo\ZumpoClient;

/**
 * Laravel Facade for ZumpoClient.
 *
 * @method static Posts posts()
 * @method static Accounts accounts()
 * @method static Profiles profiles()
 * @method static Events events()
 * @method static Ads ads()
 * @method static Inbox inbox()
 * @method static Media media()
 * @method static WebhookEndpoints webhooks()
 * @method static mixed request(string $method, string $path, array $options = [])
 *
 * @see ZumpoClient
 */
final class ZumpoFacade extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return ZumpoClient::class;
    }
}
