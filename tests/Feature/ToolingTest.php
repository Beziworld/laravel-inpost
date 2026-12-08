<?php

declare(strict_types=1);

use Beziworld\InPost\Data\ShipmentRequest;
use Beziworld\InPost\Exceptions\ApiException;
use Beziworld\InPost\Facades\InPost;
use Beziworld\InPost\InPostClient;
use Beziworld\InPost\Support\HttpLogger;
use Beziworld\InPost\Support\RetryPolicy;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\AssertionFailedError;

beforeEach(function (): void {
    config()->set('inpost.retry.sleep', 1);
});

it('retries transient failures of read requests', function (): void {
    Http::fake([SHIPX . '/v1/shipments/49' => Http::sequence()
        ->push(['status' => 503, 'error' => 'service_unavailable'], 503)
        ->push(['id' => 49, 'status' => 'confirmed'])]);

    expect(InPost::shipment(49)->status)->toBe('confirmed');

    Http::assertSentCount(2);
});

it('retries label downloads of existing shipments', function (): void {
    Http::fake([SHIPX . '/v1/organizations/1234/shipments/labels' => Http::sequence()
        ->push('', 502)
        ->push('%PDF-1.4 labels')]);

    expect(InPost::labels([49, 50]))->toBe('%PDF-1.4 labels');

    Http::assertSentCount(2);
});

it('never retries creating shipments or dispatch orders', function (): void {
    Http::fake(['*' => Http::response(['status' => 503, 'error' => 'service_unavailable'], 503)]);

    expect(fn() => InPost::createShipment(ShipmentRequest::toLocker('KRA010', 'a@b.pl', '500100200', 'small')))->toThrow(ApiException::class)
        ->and(fn() => InPost::createDispatchOrder([49], 'POINT-1'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('does not retry client errors', function (): void {
    Http::fake(['*' => Http::response(['status' => 404, 'error' => 'resource_not_found'], 404)]);

    expect(fn() => InPost::shipment(1))->toThrow(ApiException::class, 'resource_not_found');

    Http::assertSentCount(1);
});

it('gives up after the configured attempts', function (): void {
    config()->set('inpost.retry.attempts', 2);
    Http::fake(['*' => Http::response([], 502)]);

    expect(fn() => InPost::tracking('620'))->toThrow(ApiException::class);

    Http::assertSentCount(2);
});

it('can disable retrying', function (): void {
    config()->set('inpost.retry.attempts', 1);
    Http::fake(['*' => Http::response([], 500)]);

    expect(fn() => InPost::tracking('620'))->toThrow(ApiException::class);

    Http::assertSentCount(1);
});

it('retries connection errors and wraps the last one', function (): void {
    Http::fake(fn() => throw new ConnectionException('timed out'));

    expect(fn() => InPost::statuses())->toThrow(ApiException::class, 'Could not connect to InPost');
});

it('classifies transient failures', function (): void {
    expect(RetryPolicy::isTransient(new ConnectionException('x')))->toBeTrue()
        ->and(RetryPolicy::isTransient(new RuntimeException('x')))->toBeFalse();
});

it('logs requests to the configured channel without credentials', function (): void {
    config()->set('inpost.log.channel', 'inpost-test');
    $logger = Mockery::mock(Psr\Log\LoggerInterface::class);
    $logger->shouldReceive('log')->once()->withArgs(fn(string $level, string $message, array $context): bool => $level === 'info'
        && $message === 'InPost API request'
        && $context['method'] === 'GET'
        && $context['url'] === SHIPX . '/v1/shipments/49'
        && $context['status'] === 200
        && is_int($context['duration_ms'])
        && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'shipx-token'));
    Log::shouldReceive('channel')->with('inpost-test')->andReturn($logger);
    Http::fake([SHIPX . '/*' => Http::response(['id' => 49, 'status' => 'confirmed'])]);

    app()->forgetInstance(InPostClient::class);
    InPost::clearResolvedInstances();

    expect(InPost::shipment(49)->id)->toBe(49);
});

it('masks credential-like query parameters in logged URLs', function (): void {
    expect(HttpLogger::maskedUrl('https://user:pw@api.test/v1/x?token=abc&page=2'))
        ->toBe('https://api.test/v1/x?token=***&page=2')
        ->and(HttpLogger::maskedUrl('https://api.test/v1/x'))->toBe('https://api.test/v1/x');
});

it('adds a section to the about command', function (): void {
    Artisan::call('about', ['--only' => 'inpost', '--json' => true]);

    $about = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

    expect($about['in_post'])->toMatchArray(['environment' => 'sandbox', 'webhooks' => '/inpost/webhook', 'log_channel' => 'none'])
        ->and($about['in_post']['credentials'])->toContain('CONFIGURED')
        ->and(json_encode($about, JSON_THROW_ON_ERROR))->not->toContain('shipx-token');
});

it('pings the API', function (): void {
    InPost::fake();

    $this->artisan('inpost:ping')->expectsOutputToContain('1 shipments in the organization')->assertSuccessful();

    InPost::assertSent(fn(Request $request): bool => str_contains($request->url(), 'per_page=1'));
});

it('reports a failed ping', function (): void {
    Http::fake(['*' => Http::response(['status' => 401, 'error' => 'token_invalid', 'message' => 'Token is missing or invalid.'], 401)]);

    $this->artisan('inpost:ping')->expectsOutputToContain('token_invalid')->assertFailed();
});

it('fakes the whole shipping flow', function (): void {
    InPost::fake();

    $shipment = InPost::createShipment(ShipmentRequest::toLocker('KRA010', 'jan@example.com', '500100200', 'medium', 'order-7'));
    $confirmed = InPost::shipment($shipment->id);

    expect($shipment->status)->toBe('created')
        ->and($confirmed->isConfirmed())->toBeTrue()
        ->and(InPost::label($confirmed->id))->toStartWith('%PDF')
        ->and(InPost::labels([49]))->toStartWith('%PDF')
        ->and(InPost::tracking('620000000000000000000049')->isDelivered())->toBeTrue()
        ->and(InPost::points()[0]->name)->toBe('KRA010')
        ->and(InPost::point('KRA010')?->isOperating())->toBeTrue()
        ->and(InPost::shipments()['count'])->toBe(1)
        ->and(InPost::statuses())->toBe(['delivered' => 'Dostarczona'])
        ->and(InPost::createDispatchOrder([49], 'POINT-1'))->toBe(['id' => 7, 'status' => 'new']);

    InPost::cancelShipment(49);

    InPost::assertShipmentCreated(fn(array $body): bool => $body['reference'] === 'order-7');
    InPost::assertLabelRequested(49);
    InPost::assertPickupOrdered();
    InPost::assertSent(fn(Request $request): bool => $request->method() === 'DELETE');
    InPost::assertSentCount(11);
    expect(InPost::recorded())->toHaveCount(11);
});

it('fakes production hosts', function (): void {
    config()->set('inpost.sandbox', false);
    app()->forgetInstance(Beziworld\InPost\InPostConfig::class);
    app()->forgetInstance(InPostClient::class);
    InPost::clearResolvedInstances();
    InPost::fake();

    expect(InPost::shipment(49)->id)->toBe(49);

    InPost::assertSent(fn(Request $request): bool => str_starts_with($request->url(), 'https://api-shipx-pl.easypack24.net/'));
});

it('accepts response overrides', function (): void {
    InPost::fake(['/v1/tracking/*' => ['tracking_number' => '620', 'status' => 'ready_to_pickup']]);

    expect(InPost::tracking('620')->isReadyToPickup())->toBeTrue();
});

it('fails assertions when nothing matches', function (): void {
    InPost::fake();
    InPost::assertNothingSent();
    InPost::assertNotSent();

    InPost::label(50);

    expect(fn() => InPost::assertShipmentCreated())->toThrow(AssertionFailedError::class)
        ->and(fn() => InPost::assertLabelRequested(49))->toThrow(AssertionFailedError::class)
        ->and(fn() => InPost::assertPickupOrdered())->toThrow(AssertionFailedError::class);
});

it('ignores requests to other services in assertions', function (): void {
    InPost::fake();
    Http::fake(['https://other.test/*' => Http::response([])]);
    Http::get('https://other.test/ping');

    InPost::assertNothingSent();
});
