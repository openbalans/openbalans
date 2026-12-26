<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions;

use InvalidArgumentException;
use Openbalans\Core\Extensions\Installed;
use Stringable;

/**
 * Who or what asks for an action, on whose behalf, and through which extension if any (AUD-1). As text "kind:id", such
 * as "user:5"; the extension is a package name of its own.
 */
final readonly class Requester implements Stringable
{
    /** @param  string|null  $extension  the package of the extension it acts through, which limits it further (ADR-0017) */
    public function __construct(public RequesterKind $kind, public string $id, public ?self $onBehalfOf = null, public ?string $extension = null)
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

        if ($extension !== null && ! Installed::isPackage($extension)) {
            throw new InvalidArgumentException('An extension is named by its package, such as "acme/bank", of at most 99 characters.');
        }

        if ($onBehalfOf?->extension !== null) {
            throw new InvalidArgumentException('The extension is named by the one who asks, not by the one it acts for.');
        }
    }

    /** Null when any part cannot be read, so the runner refuses it. */
    public static function parse(?string $requester, ?string $onBehalfOf = null, ?string $extension = null): ?self
    {
        [$kind, $id] = [...explode(':', (string) $requester, 2), ''];
        $kind = RequesterKind::tryFrom($kind);
        $other = $onBehalfOf === null ? null : self::parse($onBehalfOf);

        if ($kind === null || ($onBehalfOf !== null && ! $other instanceof self)) {
            return null;
        }

        try {
            return new self($kind, $id, $other, $extension);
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
