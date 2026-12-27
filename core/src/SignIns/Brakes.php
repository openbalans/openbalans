<?php

declare(strict_types=1);

namespace Openbalans\Core\SignIns;

use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Openbalans\Core\Models\SignInBrake;
use SensitiveParameter;

/**
 * Makes tries wait for each other and counts the failures of an IP address. In the database, so it also holds with several
 * servers, without Redis (HOST-1) and after the cache was emptied. Lock the IP address first, then the email address, and both
 * before anything else.
 */
final readonly class Brakes
{
    private const int EMAIL_SECONDS = 15 * 60;

    public function __construct(private Visitor $visitor, private Repository $config) {}

    public function lockIp(Limit $limit): SignInBrake
    {
        return $this->lock("ip:{$limit->purpose}:{$this->network()}", $limit->seconds);
    }

    /** Of one agent connection, whatever its address. */
    public function lockAgent(int $connection, Limit $limit): SignInBrake
    {
        return $this->lock("agent:{$connection}:{$limit->purpose}", $limit->seconds);
    }

    /** Also for an address that nobody has, because a wait for known ones only would give those away. Stored as a keyed hash. */
    public function lockEmail(#[SensitiveParameter] string $email): void
    {
        $this->lock('email:'.hash_hmac('sha256', $email, $this->config->string('app.key')), self::EMAIL_SECONDS);
    }

    /** 0 when this IP address may try. */
    public function secondsToWait(Limit $limit, SignInBrake $brake): int
    {
        $recent = $this->recent($limit, $brake);

        return count($recent) < $limit->failures ? 0 : $recent[0] + $limit->seconds - Date::now()->getTimestamp();
    }

    public function countFailure(Limit $limit, SignInBrake $brake): void
    {
        $brake->update(['failures' => [...$this->recent($limit, $brake), Date::now()->getTimestamp()]]);
    }

    /** True once per waiting period, so a stranger cannot fill the log by going on. */
    public function isNewWait(SignInBrake $brake, int $secondsToWait): bool
    {
        if ($brake->wait_logged_until?->isFuture() === true) {
            return false;
        }

        return $brake->update(['wait_logged_until' => Date::now()->addSeconds($secondsToWait)]);
    }

    private function lock(string $id, int $seconds): SignInBrake
    {
        try {
            SignInBrake::query()->upsert([['id' => $id, 'failures' => '[]', 'expires_at' => Date::now()->addSeconds($seconds)]], ['id'], ['expires_at']);
        } catch (UniqueConstraintViolationException) {
            // Only on SQL Server: another try has just made the row.
        }

        return SignInBrake::query()->lockForUpdate()->findOrFail($id);
    }

    /** @return list<int> */
    private function recent(Limit $limit, SignInBrake $brake): array
    {
        $since = Date::now()->getTimestamp() - $limit->seconds;

        return array_values(array_filter($brake->failures, fn (int $failure): bool => $failure > $since));
    }

    /** An IPv6 user usually has a whole /64, so that counts as one. */
    private function network(): string
    {
        $packed = filter_var($this->visitor->ip(), FILTER_VALIDATE_IP) === false ? false : inet_pton((string) $this->visitor->ip());

        if ($packed === false) {
            return 'unknown';
        }

        if (str_starts_with($packed, str_repeat("\0", 10)."\xff\xff")) {
            $packed = substr($packed, 12);
        }

        return (string) inet_ntop(strlen($packed) === 16 ? substr($packed, 0, 8).str_repeat("\0", 8) : $packed);
    }
}
