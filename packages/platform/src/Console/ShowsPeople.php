<?php

declare(strict_types=1);

namespace Openbalans\Platform\Console;

use Openbalans\Contracts\Actions\Refused;
use Openbalans\Platform\Actions\Administrations\Person;
use Symfony\Component\Console\Formatter\OutputFormatter;

/** For commands that do something with the account of somebody, after a look and a yes. */
trait ShowsPeople
{
    private function describe(int $user, string $name, bool $isSuspended = false): string
    {
        return OutputFormatter::escape($name)." (number {$user}".($isSuspended ? ', suspended)' : ')');
    }

    private function showAccount(string $label, Person $person, string $madeOn, ?Person $inviter): void
    {
        $this->line("{$label}: {$this->describe($person->user, $person->name)}, account made on {$madeOn}");
        $this->line('This account was '.($inviter instanceof Person ? "invited by {$this->describe($inviter->user, $inviter->name)}" : 'not invited by anybody').'. Nobody checked that the address belongs to this person.');
    }

    private function isYes(string $question): bool
    {
        if ($this->option('force') === true || $this->confirm($question)) {
            return true;
        }

        $this->components->error('Nothing has changed. Without a terminal, add --force to confirm.');

        return false;
    }

    private function showRefusal(Refused $refused): int
    {
        $fields = array_map(fn (string $name, string $code): string => "{$name}: {$code}", array_keys($refused->fields), $refused->fields);
        $this->components->error("Nothing has changed ({$refused->refusal}). ".implode(', ', $fields));

        return self::FAILURE;
    }
}
