<?php

declare(strict_types=1);

namespace Beziworld\InPost\Facades;

use Beziworld\InPost\InPostClient;
use Beziworld\InPost\Testing\InPostFake;
use Closure;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Facade;

/**
 * @method static \Beziworld\InPost\Data\Shipment createShipment(\Beziworld\InPost\Data\ShipmentRequest $request)
 * @method static \Beziworld\InPost\Data\Shipment shipment(int $id)
 * @method static array{items: list<\Beziworld\InPost\Data\Shipment>, count: int, page: int, perPage: int} shipments(array<string, scalar> $filters = [], int $page = 1, int $perPage = 25)
 * @method static void cancelShipment(int $id)
 * @method static string label(int $shipmentId, string $format = 'pdf', string $type = 'A6')
 * @method static string labels(list<int> $shipmentIds, string $format = 'pdf', string $type = 'A6')
 * @method static array<array-key, mixed> createDispatchOrder(list<int> $shipmentIds, \Beziworld\InPost\Data\Address|string $from, ?string $name = null, ?string $phone = null, ?string $email = null, ?string $comment = null)
 * @method static \Beziworld\InPost\Data\Tracking tracking(string $trackingNumber)
 * @method static list<\Beziworld\InPost\Data\Point> points(array<string, scalar> $filters = [], int $page = 1, int $perPage = 25)
 * @method static \Beziworld\InPost\Data\Point|null point(string $name)
 * @method static array<string, string> statuses(string $language = 'pl_PL')
 * @method static \Illuminate\Support\HtmlString geowidget(string $onPoint = 'onInPostPointSelected', string $config = 'parcelCollect', string $language = 'pl')
 *
 * @see InPostClient
 */
final class InPost extends Facade
{
    /**
     * Replaces ShipX HTTP responses with canned ones for the current test.
     *
     * @param array<string, mixed> $responses Overrides keyed by an API path pattern, see InPostFake::fake().
     */
    public static function fake(array $responses = []): InPostFake
    {
        /** @var array<string, array<array-key, mixed>|\GuzzleHttp\Promise\PromiseInterface|\Illuminate\Http\Client\Response|(Closure(\Illuminate\Http\Client\Request): mixed)> $responses */
        return self::testDouble()->fake($responses);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertSent(?Closure $callback = null): void
    {
        self::testDouble()->assertSent($callback);
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     */
    public static function assertNotSent(?Closure $callback = null): void
    {
        self::testDouble()->assertNotSent($callback);
    }

    public static function assertSentCount(int $count): void
    {
        self::testDouble()->assertSentCount($count);
    }

    public static function assertNothingSent(): void
    {
        self::testDouble()->assertNothingSent();
    }

    /**
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public static function assertShipmentCreated(?Closure $callback = null): void
    {
        self::testDouble()->assertShipmentCreated($callback);
    }

    public static function assertLabelRequested(?int $shipmentId = null): void
    {
        self::testDouble()->assertLabelRequested($shipmentId);
    }

    public static function assertPickupOrdered(): void
    {
        self::testDouble()->assertPickupOrdered();
    }

    /**
     * @param (Closure(\Illuminate\Http\Client\Request): bool)|null $callback
     * @return \Illuminate\Support\Collection<int, \Illuminate\Http\Client\Request>
     */
    public static function recorded(?Closure $callback = null): \Illuminate\Support\Collection
    {
        return self::testDouble()->recorded($callback);
    }

    protected static function getFacadeAccessor(): string
    {
        return InPostClient::class;
    }

    private static function testDouble(): InPostFake
    {
        return new InPostFake(static::getFacadeApplication()?->make(HttpFactory::class) ?? new HttpFactory());
    }
}
