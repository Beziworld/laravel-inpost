<?php

declare(strict_types=1);

namespace Beziworld\InPost\Console;

use Beziworld\InPost\Exceptions\InPostException;
use Beziworld\InPost\InPostClient;
use Illuminate\Console\Command;

/**
 * Verifies the token and the organization id with a read-only request that lists one shipment.
 */
final class PingCommand extends Command
{
    /** @var string */
    protected $signature = 'inpost:ping';

    /** @var string */
    protected $description = 'Check the InPost ShipX credentials and connection with a read-only request';

    public function handle(): int
    {
        try {
            $client = $this->laravel->make(InPostClient::class);
            $shipments = $client->shipments([], 1, 1);
        } catch (InPostException $exception) {
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Connected to InPost ShipX (%s): %d shipments in the organization.',
            $client->config()->sandbox ? 'sandbox' : 'production',
            $shipments['count'],
        ));

        return self::SUCCESS;
    }
}
