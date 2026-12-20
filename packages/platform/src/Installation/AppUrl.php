<?php

declare(strict_types=1);

namespace Openbalans\Platform\Installation;

use Illuminate\Contracts\Config\Repository;

/** The address of this installation, from APP_URL. */
final readonly class AppUrl
{
    private const array OWN_COMPUTER = ['localhost', '127.0.0.1', '[::1]'];

    public function __construct(private Repository $config) {}

    public function url(): string
    {
        return rtrim($this->config->string('app.url'), '/');
    }

    /** Empty when there is none. */
    public function host(): string
    {
        $host = parse_url($this->url(), PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : '';
    }

    /** Scheme, host name and port only, as a browser writes it. */
    public function origin(): string
    {
        $scheme = strtolower((string) parse_url($this->url(), PHP_URL_SCHEME));
        $port = parse_url($this->url(), PHP_URL_PORT);
        $isDefault = $port === ($scheme === 'https' ? 443 : 80);

        return "{$scheme}://{$this->host()}".(is_int($port) && ! $isDefault ? ":{$port}" : '');
    }

    /**
     * Browsers only have them for a name, never for an IP address, and without HTTPS only for localhost. A name with other
     * letters has to be in APP_URL as browsers send it, starting with xn--.
     */
    public function allowsPasskeys(): bool
    {
        $host = $this->host();
        // An IP address has no letter in its last part, also with a dot at the end.
        $isName = preg_match('/^([a-z0-9-]+\.)*[0-9-]*[a-z][a-z0-9-]*$/D', $host) === 1;

        return $isName && ($host === 'localhost' || str_starts_with($this->origin(), 'https://'));
    }

    /** Only then it works without HTTPS. */
    public function isOwnComputer(): bool
    {
        return self::isOwn($this->host());
    }

    public static function isOwn(string $host): bool
    {
        return in_array($host, self::OWN_COMPUTER, true);
    }
}
