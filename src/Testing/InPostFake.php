<?php

declare(strict_types=1);

namespace Beziworld\InPost\Testing;

use Beziworld\InPost\InPostConfig;
use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Assert as PHPUnit;

/**
 * Test double for applications that use the InPost client.
 *
 * It works at the HTTP layer: it registers canned ShipX responses on the
 * application's HTTP client factory, so the real client and its data objects
 * run unchanged while no request leaves the test. Assertions inspect only the
 * requests sent to the ShipX hosts (sandbox and production).
 */
final class InPostFake
{
    private const string PDF = "%PDF-1.4\n% fake InPost label\n";

    public function __construct(private readonly HttpFactory $http) {}

    /**
     * Registers the canned responses.
     *
     * @param array<string, array<array-key, mixed>|PromiseInterface|Response|(Closure(Request): mixed)> $responses
     *        Overrides keyed by an API path pattern such as "/v1/tracking/*" or "/v1/shipments/*".
     *        An array becomes a JSON response with HTTP 200 (201 for dispatch orders). Overrides are
     *        matched before the defaults.
     */
    public function fake(array $responses = []): self
    {
        $stubs = [];

        foreach ($responses + self::defaults() as $path => $response) {
            foreach (self::hosts() as $host) {
                $stubs[$host . '/' . ltrim($path, '/')] = is_array($response)
                    ? HttpFactory::response($response, str_ends_with($path, '/dispatch_orders') ? 201 : 200)
                    : $response;
            }
        }

        $this->http->fake($stubs);

        return $this;
    }

    /**
     * Asserts that at least one ShipX request matched the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isNotEmpty(), 'No matching InPost request was sent.');
    }

    /**
     * @param (Closure(Request): bool)|null $callback
     */
    public function assertNotSent(?Closure $callback = null): void
    {
        PHPUnit::assertTrue($this->recorded($callback)->isEmpty(), 'An unexpected InPost request was sent.');
    }

    public function assertSentCount(int $count): void
    {
        PHPUnit::assertCount($count, $this->recorded(), sprintf('Expected %d InPost requests, %d were sent.', $count, $this->recorded()->count()));
    }

    public function assertNothingSent(): void
    {
        $this->assertSentCount(0);
    }

    /**
     * Asserts that a shipment was created, optionally matching the decoded request body.
     *
     * @param (Closure(array<array-key, mixed>): bool)|null $callback
     */
    public function assertShipmentCreated(?Closure $callback = null): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && preg_match('#/v1/organizations/[^/]+/shipments$#', self::path($request)) === 1
            && ($callback === null || $callback($request->data())));
    }

    /**
     * Asserts that a label was downloaded, optionally for the given shipment id.
     */
    public function assertLabelRequested(?int $shipmentId = null): void
    {
        $this->assertSent(static function (Request $request) use ($shipmentId): bool {
            $path = self::path($request);

            if ($request->method() === 'GET' && preg_match('#/v1/shipments/(\d+)/label$#', $path, $matches) === 1) {
                return $shipmentId === null || (int) $matches[1] === $shipmentId;
            }

            $ids = $request->data()['shipment_ids'] ?? null;

            return $request->method() === 'POST'
                && str_ends_with($path, '/shipments/labels')
                && ($shipmentId === null || (is_array($ids) && in_array($shipmentId, $ids, true)));
        });
    }

    /**
     * Asserts that a courier pickup (dispatch order) was ordered.
     */
    public function assertPickupOrdered(): void
    {
        $this->assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && str_ends_with(self::path($request), '/dispatch_orders'));
    }

    /**
     * Requests sent to ShipX, optionally filtered by the callback.
     *
     * @param (Closure(Request): bool)|null $callback
     * @return Collection<int, Request>
     */
    public function recorded(?Closure $callback = null): Collection
    {
        $hosts = array_map(static fn(string $url): mixed => parse_url($url, PHP_URL_HOST), self::hosts());

        return $this->http->recorded()
            ->map(static fn(array $pair): Request => $pair[0])
            ->filter(static fn(Request $request): bool => in_array(parse_url($request->url(), PHP_URL_HOST), $hosts, true)
                && ($callback === null || $callback($request)))
            ->values();
    }

    /**
     * @return list<string>
     */
    private static function hosts(): array
    {
        return [InPostConfig::SANDBOX_URL, InPostConfig::PRODUCTION_URL];
    }

    /**
     * @return array<string, array<array-key, mixed>|PromiseInterface|(Closure(Request): mixed)>
     */
    private static function defaults(): array
    {
        $shipment = [
            'id' => 49,
            'status' => 'confirmed',
            'tracking_number' => '620000000000000000000049',
            'service' => 'inpost_locker_standard',
            'reference' => 'order-1001',
            'custom_attributes' => ['target_point' => 'KRA010'],
            'created_at' => '2026-11-04T12:00:00.000+01:00',
        ];
        $point = [
            'name' => 'KRA010',
            'type' => ['parcel_locker'],
            'status' => 'Operating',
            'location' => ['latitude' => 50.06, 'longitude' => 19.94],
            'location_description' => 'Przy sklepie',
            'address_details' => ['city' => 'Kraków', 'post_code' => '30-001', 'street' => 'Długa', 'building_number' => '5'],
            'functions' => ['parcel_collect', 'parcel_send'],
            'payment_available' => true,
            'location_247' => true,
        ];

        return [
            '/v1/organizations/*/shipments/labels' => HttpFactory::response(self::PDF, 200, ['Content-Type' => 'application/pdf']),
            '/v1/organizations/*/dispatch_orders' => ['id' => 7, 'status' => 'new'],
            '/v1/organizations/*/shipments*' => static fn(Request $request): PromiseInterface => $request->method() === 'POST'
                ? HttpFactory::response(['status' => 'created', 'tracking_number' => null] + $shipment, 201)
                : HttpFactory::response(['count' => 1, 'page' => 1, 'per_page' => 25, 'items' => [$shipment]]),
            '/v1/shipments/*/label*' => HttpFactory::response(self::PDF, 200, ['Content-Type' => 'application/pdf']),
            '/v1/shipments/*' => static fn(Request $request): PromiseInterface => $request->method() === 'DELETE'
                ? HttpFactory::response('', 204)
                : HttpFactory::response($shipment),
            '/v1/tracking/*' => [
                'tracking_number' => '620000000000000000000049',
                'service' => 'inpost_locker_standard',
                'status' => 'delivered',
                'custom_attributes' => ['target_machine_id' => 'KRA010'],
                'tracking_details' => [
                    ['status' => 'delivered', 'origin_status' => 'DOR', 'agency' => null, 'location' => 'KRA010', 'datetime' => '2026-11-05T10:00:00.000+01:00'],
                    ['status' => 'confirmed', 'origin_status' => 'CRE', 'agency' => null, 'location' => null, 'datetime' => '2026-11-04T12:00:00.000+01:00'],
                ],
            ],
            '/v1/points/*' => $point,
            '/v1/points*' => ['count' => 1, 'page' => 1, 'per_page' => 25, 'items' => [$point]],
            '/v1/statuses*' => ['items' => [['name' => 'delivered', 'title' => 'Dostarczona', 'description' => 'Przesyłka dostarczona.']]],
        ];
    }

    private static function path(Request $request): string
    {
        $path = parse_url($request->url(), PHP_URL_PATH);

        return is_string($path) ? $path : '';
    }
}
