<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Utf16;

/** Who is at the other end of this request, as IdentifyVisitor found out. Empty in jobs and commands. */
final class Visitor
{
    private ?string $ip = null;

    private ?string $device = null;

    private ?SignIn $signIn = null;

    public function arrive(?string $ip, ?string $device, ?SignIn $signIn = null): void
    {
        $this->ip = $ip;
        // Anybody can send anything, and it is shown in lists.
        $this->device = $device === null ? null : Utf16::cut((string) preg_replace('/[\p{Cc}\p{Cf}]/u', ' ', mb_scrub($device)), 255);
        $this->signIn = $signIn;
    }

    /** @return array{?string, ?string, ?SignIn} to arrive with again */
    public function snapshot(): array
    {
        return [$this->ip, $this->device, $this->signIn];
    }

    public function ip(): ?string
    {
        return $this->ip;
    }

    public function device(): ?string
    {
        return $this->device;
    }

    /** The number of the current sign-in. */
    public function signIn(): ?int
    {
        return $this->signIn?->id;
    }

    /** For Entrance. */
    public function requester(): Requester
    {
        return $this->signIn instanceof SignIn
            ? new Requester(RequesterKind::User, (string) $this->signIn->user_id)
            : new Requester(RequesterKind::Guest, 'guest');
    }
}
