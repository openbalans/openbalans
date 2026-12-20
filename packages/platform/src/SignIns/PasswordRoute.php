<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Openbalans\Platform\Models\RecoveryCode;
use Openbalans\Platform\Models\User;
use RuntimeException;
use SensitiveParameter;

/**
 * A password together with an app code or a recovery code, and the brakes on guessing them (ASVS 6.1.1). For signing in and for confirming.
 * A failure is an outcome and not an exception, because the counters have to stay.
 */
final readonly class PasswordRoute
{
    private const int FAILURES_BEFORE_WAIT = 5;

    private const int MAX_WAIT_MINUTES = 15;

    public const int MAX_CODE_FAILURES = 10;

    public function __construct(private Brakes $brakes, private Passwords $passwords, private Totp $totp, private RecoveryCodes $recoveryCodes) {}

    /**
     * Locks the IP address, the email address and then the user, so two tries at the same time cannot pass a limit together.
     * Every failure takes the same locks and does the same work, whether somebody has the email address or not.
     *
     * @param  string  $email  normalized, or empty when it is no email address
     * @param  bool  $isConfirming  leaves wrong passwords to the counter of the sign-in, so a stranger cannot make this person wait
     */
    public function try(#[SensitiveParameter] string $email, #[SensitiveParameter] string $password, #[SensitiveParameter] string $code, bool $isConfirming = false): SignInTry
    {
        $limit = Limit::password();
        $brake = $this->brakes->lockIp($limit);
        $secondsToWait = $this->brakes->secondsToWait($limit, $brake);

        if ($secondsToWait > 0) {
            return new SignInTry(SignInResult::IpWaits, secondsToWait: $secondsToWait, isRepeat: ! $this->brakes->isNewWait($brake, $secondsToWait));
        }

        $this->brakes->lockEmail($email);
        $user = User::query()->where('email', $email)->lockForNoKeyUpdate()->first();
        $secret = $this->secretOf($user);
        $isPassword = $this->passwords->check($password, $user?->password);
        $window = $this->totp->window($secret, $code, $user?->totp_last_window);
        $recoveryCode = $this->recoveryCodes->find($user->id ?? 0, $code);
        $result = $this->judge($user, $secret !== null, $isPassword, $window !== null, $recoveryCode instanceof RecoveryCode, $isConfirming);
        $changes = $this->counters($user, $result);
        $changes = $isConfirming ? ['code_failures' => $changes['code_failures']] : $changes;

        if ($result === SignInResult::Accepted) {
            $changes = [...$changes, 'totp_last_window' => $window ?? $user?->totp_last_window, ...$this->renewed($user, $password, $secret)];
            $this->recoveryCodes->use($recoveryCode);
        } else {
            $this->brakes->countFailure($limit, $brake);
        }

        User::query()->whereKey($user->id ?? 0)->update($changes);

        return new SignInTry($result, $user?->id, usedRecoveryCode: $recoveryCode?->used_at !== null);
    }

    /** Null when there is none, or when it is damaged or its key is gone. */
    private function secretOf(?User $user): ?string
    {
        try {
            $secret = $user?->appSecret();
        } catch (DecryptException) {
            $secret = '';
        }

        if (! $user instanceof User || $secret === null || Totp::isSecret($secret)) {
            return $secret;
        }

        report(new RuntimeException("The app secret of user {$user->id} cannot be read. Is its key in APP_PREVIOUS_KEYS?"));

        return null;
    }

    /** A recovery code is for whoever lost the app, so it also works without its secret or after too many wrong codes. */
    private function judge(?User $user, bool $hasSecret, bool $isPassword, bool $isCode, bool $isRecoveryCode, bool $isConfirming): SignInResult
    {
        return match (true) {
            ! $user instanceof User => SignInResult::UnknownEmail,
            $user->blocked_at !== null => SignInResult::Blocked,
            $user->password === null || $user->totp_confirmed_at === null || (! $hasSecret && ! $isRecoveryCode) => SignInResult::NoMethod,
            $user->code_failures >= self::MAX_CODE_FAILURES && ! $isRecoveryCode => SignInResult::TooManyCodes,
            ! $isConfirming && $user->password_wait_until?->isFuture() === true => SignInResult::UserWaits,
            ! $isPassword => SignInResult::WrongPassword,
            ! $isCode && ! $isRecoveryCode => SignInResult::WrongCode,
            default => SignInResult::Accepted,
        };
    }

    /** @return array{password_failures: int, code_failures: int, password_wait_until: CarbonInterface|null} */
    private function counters(?User $user, SignInResult $result): array
    {
        $passwords = $user->password_failures ?? 0;
        $codes = $user->code_failures ?? 0;

        return match ($result) {
            SignInResult::Accepted => ['password_failures' => 0, 'code_failures' => 0, 'password_wait_until' => null],
            SignInResult::WrongCode => ['password_failures' => 0, 'code_failures' => $codes + 1, 'password_wait_until' => null],
            SignInResult::WrongPassword => ['password_failures' => $passwords + 1, 'code_failures' => $codes, 'password_wait_until' => Date::now()->addMinutes($this->minutesToWait($passwords + 1))],
            default => ['password_failures' => $passwords, 'code_failures' => $codes, 'password_wait_until' => $user?->password_wait_until],
        };
    }

    /**
     * The password at the cost of today, and the app secret with the APP_KEY of today (SEC-7).
     *
     * @return array<string, string>
     */
    private function renewed(?User $user, #[SensitiveParameter] string $password, #[SensitiveParameter] ?string $secret): array
    {
        return array_filter([
            'password' => $this->passwords->renewed($password, (string) $user?->password),
            'totp_secret' => $secret === null ? null : Crypt::encryptString($secret),
        ]);
    }

    private function minutesToWait(int $failures): int
    {
        return $failures < self::FAILURES_BEFORE_WAIT ? 0 : min(self::MAX_WAIT_MINUTES, 2 ** min(4, $failures - self::FAILURES_BEFORE_WAIT));
    }
}
