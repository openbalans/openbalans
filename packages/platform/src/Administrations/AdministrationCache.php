<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Closure;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/** The default cache store, with the current administration in every key (DATA-2). */
final class AdministrationCache
{
    public function get(string $key): mixed
    {
        return Cache::get($this->key($key));
    }

    public function put(string $key, mixed $value, int $seconds): void
    {
        Cache::put($this->key($key), $value, $seconds);
    }

    public function add(string $key, mixed $value, int $seconds): bool
    {
        return Cache::add($this->key($key), $value, $seconds);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function remember(string $key, int $seconds, Closure $callback): mixed
    {
        return Cache::remember($this->key($key), $seconds, $callback);
    }

    public function forget(string $key): void
    {
        Cache::forget($this->key($key));
    }

    public function lock(string $key, int $seconds): Lock
    {
        return Cache::lock($this->key($key), $seconds);
    }

    private function key(string $key): string
    {
        return 'administration:'.app(CurrentAdministration::class)->id().':'.$key;
    }
}
