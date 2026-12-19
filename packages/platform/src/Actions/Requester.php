<?php

declare(strict_types=1);

namespace Openbalans\Platform\Actions;

use InvalidArgumentException;
use Stringable;

/** Who or what asks for an action, and on whose behalf (AUD-1). As text "kind:id", such as "user:5". */
final readonly class Requester implements Stringable
{
    public function __construct(public RequesterKind $kind, public string $id, public ?self $onBehalfOf = null)
    {
        // Too strict for an email address, because it ends up in the log.
        if (preg_match('/^[\w.-]{1,50}$/D', $id) !== 1) {
            throw new InvalidArgumentException('The id of a requester has at most 50 letters, digits, dots, dashes and underscores.');
        }

        if ($onBehalfOf?->onBehalfOf instanceof self || $onBehalfOf?->kind === RequesterKind::Ai) {
            throw new InvalidArgumentException('A requester acts for one other, which is not AI and acts for itself.');
        }

        if ($kind === RequesterKind::Ai && $onBehalfOf?->kind !== RequesterKind::User) {
            throw new InvalidArgumentException('AI always acts on behalf of a user.');
        }
    }

    /** Null when any part cannot be read, so the runner refuses it. */
    public static function parse(?string $requester, ?string $onBehalfOf = null): ?self
    {
        [$kind, $id] = [...explode(':', (string) $requester, 2), ''];
        $kind = RequesterKind::tryFrom($kind);
        $other = $onBehalfOf === null ? null : self::parse($onBehalfOf);

        if ($kind === null || ($onBehalfOf !== null && ! $other instanceof self)) {
            return null;
        }

        try {
            return new self($kind, $id, $other);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /** The number of a person who asks for themselves, otherwise null. One spelling per user, so the log always names the same requester. */
    public function user(): ?int
    {
        $isPerson = $this->kind === RequesterKind::User && ! $this->onBehalfOf instanceof self;

        return $isPerson && (string) (int) $this->id === $this->id ? (int) $this->id : null;
    }

    public function __toString(): string
    {
        return "{$this->kind->value}:{$this->id}";
    }
}
