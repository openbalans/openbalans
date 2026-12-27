<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Installation;

use Illuminate\Database\Eloquent\Builder;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\InstallationRight;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\SecurityEvent;

/**
 * The newest first.
 *
 * @implements Action<ViewSecurityLogInput, SecurityLogPage>
 */
#[Operation('installation.view_security_log', Permission::Read, scope: Scope::Installation, installationRight: InstallationRight::ManageInstallation)]
final readonly class ViewSecurityLog implements Action
{
    private const int PAGE = 50;

    protected function handle(ViewSecurityLogInput $input, Changes $changes): SecurityLogPage
    {
        $changes->of('installation', 1);
        $query = SecurityEvent::query()->latest('id')->limit(self::PAGE);

        if ($input->kind instanceof SecurityEventKind) {
            $query->where('kind', $input->kind);
        }

        if ($input->withoutReads) {
            $query->where(fn (Builder $events): Builder => $events->whereNotNull('changes')->orWhereNotNull('outcome')->orWhere('result', '<>', 'succeeded'));
        }

        if ($input->before !== null) {
            $query->where('id', '<', $input->before);
        }

        return new SecurityLogPage(array_values($query->get()->map($this->describe(...))->all()));
    }

    private function describe(SecurityEvent $event): SecurityLogEntry
    {
        return new SecurityLogEntry(
            $event->id, $event->occurred_at->toIso8601ZuluString(), $event->kind, $event->action, $event->result, $event->refusal, $event->outcome,
            $event->requester, $event->on_behalf_of, $event->entry_point, $event->subject_type, $event->subject_id, $event->changes ?? [], $event->reason,
        );
    }
}
