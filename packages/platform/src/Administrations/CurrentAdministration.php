<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Closure;
use Illuminate\Broadcasting\PendingBroadcast;
use Illuminate\Foundation\Bus\PendingDispatch;
use LogicException;

/** Lives as long as one request or job. Resolve it when needed; never keep it in a singleton. */
final class CurrentAdministration
{
    private ?int $id = null;

    private bool $isLocked = false;

    public function set(?int $id): void
    {
        if ($this->isLocked && $id !== $this->id) {
            throw new LogicException('The administration cannot change during an action.');
        }

        $this->id = $id;
    }

    public function id(): int
    {
        return $this->id ?? throw new NoCurrentAdministration;
    }

    public function find(): ?int
    {
        return $this->id;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return (T is PendingDispatch|PendingBroadcast ? null : T)
     */
    public function run(int $id, Closure $callback): mixed
    {
        $previous = $this->id;
        $this->set($id);

        try {
            $result = $callback();

            // Laravel queues these when they are destroyed, which must happen in this administration.
            if ($result instanceof PendingDispatch || $result instanceof PendingBroadcast) {
                $result = null;
            }

            return $result;
        } finally {
            $this->id = $previous;
        }
    }

    /**
     * For the runner: one action works in one administration, with its permission and its log.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function lock(Closure $callback): mixed
    {
        $previous = $this->isLocked;
        $this->isLocked = true;

        try {
            return $callback();
        } finally {
            $this->isLocked = $previous;
        }
    }
}
