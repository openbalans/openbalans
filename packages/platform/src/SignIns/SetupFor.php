<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use SensitiveParameter;
use Stringable;

/** For whom a sign-in method is being set up or used to confirm, so a challenge or app secret is worth nothing to another. */
final readonly class SetupFor implements Stringable
{
    private function __construct(private string $key) {}

    public static function link(#[SensitiveParameter] string $token): self
    {
        return new self('link:'.hash('sha256', $token));
    }

    public static function user(int $id): self
    {
        return new self("user:{$id}");
    }

    public function __toString(): string
    {
        return $this->key;
    }
}
