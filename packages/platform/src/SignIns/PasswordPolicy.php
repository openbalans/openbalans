<?php

declare(strict_types=1);

namespace Openbalans\Platform\SignIns;

use Illuminate\Contracts\Config\Repository;
use SensitiveParameter;

/** Which passwords somebody may choose: any characters, but long and not easy to guess (ASVS 6.2). */
final readonly class PasswordPolicy
{
    public const string TOO_SHORT = 'too_short';

    public const string TOO_LONG = 'too_long';

    public const string FORBIDDEN_WORD = 'forbidden_word';

    public const string LEAKED = 'leaked';

    public const int MAX = 128;

    private const int MIN = 15;

    public function __construct(private Repository $config, private LeakedPasswords $leaked) {}

    /** @return string|null why not, as one of the codes above */
    public function problem(#[SensitiveParameter] string $password, string $name, #[SensitiveParameter] string $email): ?string
    {
        return match (true) {
            mb_strlen($password) < self::MIN => self::TOO_SHORT,
            mb_strlen($password) > self::MAX => self::TOO_LONG,
            $this->isForbiddenWord($password, $name, $email) => self::FORBIDDEN_WORD,
            $this->leaked->contains($password) => self::LEAKED,
            default => null,
        };
    }

    /** The whole password is one of these words, also in capitals, without spaces or with digits around it (ASVS 6.2.11). */
    private function isForbiddenWord(#[SensitiveParameter] string $password, string $name, #[SensitiveParameter] string $email): bool
    {
        $host = parse_url($this->config->string('app.url'), PHP_URL_HOST);
        $words = ['Openbalans', $this->config->string('app.name'), is_string($host) ? $host : '', $name, $email];

        return in_array($this->core($password), array_filter(array_map($this->core(...), $words)), true);
    }

    private function core(#[SensitiveParameter] string $text): string
    {
        return trim(str_replace(' ', '', mb_strtolower($text)), '0123456789');
    }
}
