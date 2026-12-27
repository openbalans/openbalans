<?php

declare(strict_types=1);

namespace Openbalans\Core\Administrations;

use Closure;
use Generator;
use Illuminate\Support\LazyCollection;
use LogicException;

/**
 * For the few classes that reach rows of several administrations: memberships, invitations, agent connections and the chosen
 * administrations of extensions. On PostgreSQL only those four tables let these rows through (ADR-0020). Lives as long as
 * one request or job, like CurrentAdministration.
 */
final class AcrossAdministrations
{
    private int $depth = 0;

    public function __construct(private readonly CurrentAdministration $administration) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Closure $callback): mixed
    {
        $this->depth++;

        try {
            return $this->now($callback);
        } finally {
            $this->depth--;
        }
    }

    /**
     * For work on the rows of one administration: inside that administration its own policy lets them through already.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function runFor(?int $administration, Closure $callback): mixed
    {
        return $administration !== null && $this->administration->find() === $administration ? $this->now($callback) : $this->run($callback);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function now(Closure $callback): mixed
    {
        $result = $callback();

        if ($result instanceof LazyCollection || $result instanceof Generator) {
            throw new LogicException('Rows across administrations cannot be read later, outside the scope.');
        }

        return $result;
    }

    public function isOn(): bool
    {
        return $this->depth > 0;
    }
}
