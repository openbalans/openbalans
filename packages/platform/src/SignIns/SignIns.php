<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Members\CurrentUser;
use Openbalans\Platform\Models\SignIn;
use Openbalans\Platform\Models\User;
use SensitiveParameter;

/** Opens, confirms and ends sign-ins. Only a hash of the token is stored. */
final readonly class SignIns
{
    private const int MAX_HOURS = 12;

    private const int MAX_CONFIRM_FAILURES = 5;

    public function __construct(private CurrentUser $user, private Visitor $visitor) {}

    /** Returns the token, which is shown nowhere else. Call it only after somebody proved who they are. */
    public function open(int $user, string $method): string
    {
        $token = $this->newToken();
        SignIn::query()->create([
            'user_id' => $user, 'token_hash' => hash('sha256', $token), 'method' => $method, 'confirmed_at' => Date::now(), 'last_seen_at' => Date::now(),
            'expires_at' => Date::now()->addHours(self::MAX_HOURS), 'ip' => $this->visitor->ip(), 'device' => $this->visitor->device(),
        ]);

        return $token;
    }

    /** Returns a new token, so a copy of the old session is not fresh too. */
    public function confirm(SignIn $signIn): string
    {
        $token = $this->newToken();
        $signIn->update(['token_hash' => hash('sha256', $token), 'confirmed_at' => Date::now(), 'confirm_failures' => 0]);

        return $token;
    }

    /**
     * After a change in how this person signs in: ends their other sign-ins, and returns a new token for this one. It stays as
     * fresh as it was, so a row of changes cannot keep it fresh. Lock the user first.
     */
    public function keepOnlyCurrent(): string
    {
        $current = $this->lockCurrent();
        $token = $this->newToken();
        SignIn::active()->where('user_id', $current->user_id)->whereKeyNot($current->id)->update(['revoked_at' => Date::now()]);
        $current->update(['token_hash' => hash('sha256', $token)]);

        return $token;
    }

    /** Whether this was one too many, which ends the sign-in: somebody else may have the browser. */
    public function countFailure(SignIn $signIn): bool
    {
        $signIn->update(['confirm_failures' => $signIn->confirm_failures + 1]);

        if ($signIn->confirm_failures < self::MAX_CONFIRM_FAILURES) {
            return false;
        }

        $this->revoke($signIn);

        return true;
    }

    public function revoke(SignIn $signIn): void
    {
        $signIn->update(['revoked_at' => Date::now()]);
    }

    /** Every one of this person, when somebody else decides. Lock the user first. */
    public function revokeAll(int $user): void
    {
        SignIn::active()->where('user_id', $user)->update(['revoked_at' => Date::now()]);
    }

    /** The one through which this person asks. */
    public function current(): SignIn
    {
        return $this->find($this->visitor->signIn() ?? 0);
    }

    /** Whether the one through which this person asks still works. Reads it again, without a lock. */
    public function isCurrentActive(): bool
    {
        return SignIn::active()->where('user_id', $this->user->id())->whereKey($this->visitor->signIn() ?? 0)->exists();
    }

    /** Reads it again after waiting for other tries. */
    public function lockCurrent(): SignIn
    {
        return SignIn::active()->where('user_id', $this->user->id())->lockForUpdate()->findOrFail($this->visitor->signIn() ?? 0);
    }

    public function isCurrent(SignIn $signIn): bool
    {
        return $signIn->id === $this->visitor->signIn();
    }

    /** Only one of this person, that still works. */
    public function find(int $signIn): SignIn
    {
        return SignIn::active()->where('user_id', $this->user->id())->findOrFail($signIn);
    }

    /** @return list<SignIn> of this person, the newest first */
    public function all(): array
    {
        return array_values(SignIn::active()->where('user_id', $this->user->id())->latest('id')->get()->all());
    }

    /** For every request. Null when the sign-in ended or the person was blocked. */
    public function see(#[SensitiveParameter] string $token): ?SignIn
    {
        $signIn = SignIn::active()->where('token_hash', hash('sha256', $token))->first();

        if (! $signIn instanceof SignIn || ! User::mayAct($signIn->user_id)) {
            return null;
        }

        if ($signIn->last_seen_at->isBefore(Date::now()->subMinute())) {
            $signIn->update(['last_seen_at' => Date::now()]);
        }

        return $signIn;
    }

    private function newToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}
