<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\SignIns;

use Openbalans\Core\Contracts\Actions\Output;

final readonly class AppQuestion implements Output
{
    /**
     * @param  string  $secret  to type into an authenticator app
     * @param  string  $url  the same as an otpauth:// address, for a QR code
     * @param  string  $sealedSecret  to send back with the first code, within an hour
     */
    public function __construct(public string $secret, public string $url, public string $sealedSecret) {}
}
