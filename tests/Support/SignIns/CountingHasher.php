<?php

declare(strict_types=1);

namespace Tests\Support\SignIns;

use Illuminate\Contracts\Hashing\Hasher;

final readonly class CountingHasher implements Hasher
{
    public function __construct(private object $counter, private Hasher $hasher) {}

    public function info($hashedValue): array
    {
        return $this->hasher->info($hashedValue);
    }

    public function make($value, array $options = []): string
    {
        return $this->hasher->make($value, $options);
    }

    public function check($value, $hashedValue, array $options = []): bool
    {
        $this->counter->checks++;

        return $this->hasher->check($value, $hashedValue, $options);
    }

    public function needsRehash($hashedValue, array $options = []): bool
    {
        return $this->hasher->needsRehash($hashedValue, $options);
    }
}
