<?php

declare(strict_types=1);

namespace Beziworld\InPost;

use Beziworld\InPost\Support\RetryPolicy;

/**
 * Immutable view of the "inpost" configuration file.
 *
 * Credentials are optional: points, tracking and statuses are public
 * endpoints, so the client works for them without a token.
 */
final readonly class InPostConfig
{
    public const string PRODUCTION_URL = 'https://api-shipx-pl.easypack24.net';

    public const string SANDBOX_URL = 'https://sandbox-api-shipx-pl.easypack24.net';

    public function __construct(
        #[\SensitiveParameter]
        public ?string $token = null,
        public ?string $organizationId = null,
        public bool $sandbox = true,
        public int $timeout = 20,
        public ?string $geowidgetToken = null,
        public int $retryAttempts = 3,
        public int $retrySleep = 200,
        public ?string $logChannel = null,
    ) {}

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        return new self(
            token: self::string($config['token'] ?? null),
            organizationId: self::string($config['organization_id'] ?? null),
            sandbox: (bool) ($config['sandbox'] ?? true),
            timeout: is_numeric($config['timeout'] ?? null) && (int) $config['timeout'] > 0 ? (int) $config['timeout'] : 20,
            geowidgetToken: self::string($config['geowidget_token'] ?? null),
            retryAttempts: self::positiveInt(data_get($config, 'retry.attempts'), 3),
            retrySleep: self::positiveInt(data_get($config, 'retry.sleep'), 200),
            logChannel: self::string(data_get($config, 'log.channel')),
        );
    }

    public function apiUrl(): string
    {
        return $this->sandbox ? self::SANDBOX_URL : self::PRODUCTION_URL;
    }

    public function retryPolicy(): RetryPolicy
    {
        return new RetryPolicy($this->retryAttempts, $this->retrySleep);
    }

    private static function positiveInt(mixed $value, int $default): int
    {
        return is_numeric($value) && (int) $value >= 1 ? (int) $value : $default;
    }

    private static function string(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
