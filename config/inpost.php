<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | ShipX credentials
    |--------------------------------------------------------------------------
    |
    | API token and organization id from Manager Paczek (My account > API).
    | The sandbox uses separate credentials from sandbox-manager.paczkomaty.pl.
    |
    */

    'token' => env('INPOST_TOKEN'),

    'organization_id' => env('INPOST_ORGANIZATION_ID'),

    'sandbox' => (bool) env('INPOST_SANDBOX', true),

    'timeout' => (int) env('INPOST_TIMEOUT', 20),

    /*
    |--------------------------------------------------------------------------
    | Retries and logging
    |--------------------------------------------------------------------------
    |
    | Connection errors, HTTP 429 and 5xx responses of read requests (shipment
    | details, labels, tracking, points, statuses) are retried with an
    | exponential delay (attempts is the total number of tries, 1 disables
    | retrying). Creating shipments and dispatch orders is never retried,
    | because ShipX offers no idempotency key and a retry could duplicate them.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'retry' => [
        'attempts' => (int) env('INPOST_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('INPOST_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('INPOST_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Geowidget
    |--------------------------------------------------------------------------
    |
    | Public token of the parcel locker map (Manager Paczek > API > Geowidget),
    | bound to the domain of the shop.
    |
    */

    'geowidget_token' => env('INPOST_GEOWIDGET_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | ShipX webhooks are not signed; requests are accepted only from the InPost
    | address range. Register the URL of the route in Manager Paczek; InPost
    | checks it with a GET request that must answer 200.
    |
    */

    'webhooks' => [
        'enabled' => (bool) env('INPOST_WEBHOOKS_ENABLED', true),
        'path' => env('INPOST_WEBHOOK_PATH', 'inpost/webhook'),
        'name' => 'inpost.webhook',
        'middleware' => ['api'],
        'allowed_ips' => ['91.216.25.0/24'],
    ],

];
