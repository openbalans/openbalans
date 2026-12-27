<?php

declare(strict_types=1);

namespace Openbalans\Core\Http;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Lang;
use Openbalans\Core\Actions\Installation\SecurityLogEntry;
use Openbalans\Core\Actions\Installation\SecurityLogPage;

/** The last lines of the security log as the overview shows them. */
final readonly class SecurityLogLines
{
    private const int SHOWN = 5;

    /** @return list<array{at: string, when: string, event: string, isKnown: bool, isDone: bool}> */
    public function of(SecurityLogPage $page): array
    {
        return array_map($this->line(...), array_slice($page->entries, 0, self::SHOWN));
    }

    /** @return array{at: string, when: string, event: string, isKnown: bool, isDone: bool} */
    private function line(SecurityLogEntry $entry): array
    {
        $key = "openbalans::admin.log.events.{$entry->action}";
        $isKnown = Lang::has($key);

        return [
            'at' => $entry->at,
            'when' => $this->when(CarbonImmutable::parse($entry->at)),
            'event' => $isKnown ? __($key, ['subject' => str_replace('--', '/', (string) $entry->subjectId)]) : $entry->action,
            'isKnown' => $isKnown,
            'isDone' => $entry->result === 'succeeded' && in_array($entry->outcome, [null, 'accepted'], true),
        ];
    }

    private function when(CarbonImmutable $at): string
    {
        $zone = config('app.timezone');
        $at = $at->setTimezone(is_string($zone) ? $zone : 'UTC')->settings(['locale' => app()->getLocale()]);
        $today = CarbonImmutable::now($at->getTimezone());

        return match (true) {
            $at->isSameDay($today) => __('openbalans::admin.log.today', ['time' => $at->format('H:i')]),
            $at->isSameDay($today->subDay()) => __('openbalans::admin.log.yesterday', ['time' => $at->format('H:i')]),
            default => $at->isoFormat(__('openbalans::admin.log.date')),
        };
    }
}
