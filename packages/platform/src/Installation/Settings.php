<?php

declare(strict_types=1);

namespace Openbalans\Platform\Installation;

use Illuminate\Contracts\Config\Repository;
use Openbalans\Platform\Actions\Installation\SettingOutput;

/** What the environment set, to read only. Of a secret it only tells whether there is one (HOST-2, SEC-12). */
final readonly class Settings
{
    /** "*" is the default connection. */
    private const array VALUES = [
        'APP_NAME' => 'app.name', 'APP_ENV' => 'app.env', 'APP_DEBUG' => 'app.debug', 'APP_URL' => 'app.url', 'HSTS_MAX_AGE' => 'app.hsts_max_age',
        'APP_LOCALE' => 'app.locale', 'APP_FALLBACK_LOCALE' => 'app.fallback_locale',
        'APP_MAINTENANCE_DRIVER' => 'app.maintenance.driver', 'APP_MAINTENANCE_STORE' => 'app.maintenance.store',
        'LOG_CHANNEL' => 'logging.default', 'LOG_STACK' => 'logging.channels.stack.channels',
        'LOG_DEPRECATIONS_CHANNEL' => 'logging.deprecations.channel', 'LOG_LEVEL' => 'logging.channels.single.level',
        'DB_CONNECTION' => 'database.default', 'DB_HOST' => 'database.connections.*.host', 'DB_PORT' => 'database.connections.*.port',
        'DB_DATABASE' => 'database.connections.*.database', 'DB_USERNAME' => 'database.connections.*.username',
        'SESSION_DRIVER' => 'session.driver', 'SESSION_LIFETIME' => 'session.lifetime', 'SESSION_ENCRYPT' => 'session.encrypt',
        'SESSION_PATH' => 'session.path', 'SESSION_DOMAIN' => 'session.domain',
        'BROADCAST_CONNECTION' => 'broadcasting.default', 'FILESYSTEM_DISK' => 'filesystems.default', 'QUEUE_CONNECTION' => 'queue.default',
        'CACHE_STORE' => 'cache.default', 'CACHE_PREFIX' => 'cache.prefix',
        'REDIS_CLIENT' => 'database.redis.client', 'REDIS_HOST' => 'database.redis.default.host', 'REDIS_PORT' => 'database.redis.default.port',
        'MAIL_MAILER' => 'mail.default', 'MAIL_SCHEME' => 'mail.mailers.smtp.scheme', 'MAIL_HOST' => 'mail.mailers.smtp.host',
        'MAIL_PORT' => 'mail.mailers.smtp.port',
        'MAIL_FROM_ADDRESS' => 'mail.from.address', 'MAIL_FROM_NAME' => 'mail.from.name',
        'AWS_DEFAULT_REGION' => 'filesystems.disks.s3.region', 'AWS_BUCKET' => 'filesystems.disks.s3.bucket',
        'AWS_USE_PATH_STYLE_ENDPOINT' => 'filesystems.disks.s3.use_path_style_endpoint',
    ];

    /** An address with a password in it counts as a secret. */
    private const array SECRETS = [
        'APP_KEY' => 'app.key', 'APP_PREVIOUS_KEYS' => 'app.previous_keys', 'DB_URL' => 'database.connections.*.url',
        'DB_PASSWORD' => 'database.connections.*.password', 'REDIS_URL' => 'database.redis.default.url', 'REDIS_PASSWORD' => 'database.redis.default.password',
        'MAIL_URL' => 'mail.mailers.smtp.url', 'MAIL_USERNAME' => 'mail.mailers.smtp.username', 'MAIL_PASSWORD' => 'mail.mailers.smtp.password',
        'AWS_ACCESS_KEY_ID' => 'filesystems.disks.s3.key', 'AWS_SECRET_ACCESS_KEY' => 'filesystems.disks.s3.secret',
    ];

    /** An address that can have a name and password in it, which are left out. */
    private const array ADDRESSES = ['APP_URL', 'DB_HOST', 'REDIS_HOST', 'MAIL_HOST'];

    public function __construct(private Repository $config) {}

    /** @return list<SettingOutput> */
    public function all(): array
    {
        $settings = [];

        foreach (self::VALUES as $name => $key) {
            $value = $this->read($key);

            if ($value !== null && in_array($name, self::ADDRESSES, true)) {
                // Up to the last @, because a password can have one, and a slash too.
                $value = (string) preg_replace('~^([a-z][a-z0-9+.-]*://)?.*@~is', '$1', $value);
            }

            $settings[] = new SettingOutput($name, $value, false, $value !== null);
        }

        foreach (self::SECRETS as $name => $key) {
            $settings[] = new SettingOutput($name, null, true, $this->read($key) !== null);
        }

        return $settings;
    }

    private function read(string $key): ?string
    {
        $default = $this->config->get('database.default');
        $value = $this->config->get(str_replace('*', is_string($default) ? $default : '', $key));
        $value = is_array($value) ? implode(',', array_filter($value, is_string(...))) : $value;

        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_int($value) => (string) $value,
            is_string($value) && $value !== '' => $value,
            default => null,
        };
    }
}
