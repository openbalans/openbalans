<?php

declare(strict_types=1);

namespace Openbalans\Core\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;
use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Agents\OAuth\AuthorizationCodes;
use Openbalans\Core\Models\AgentGrant;
use Openbalans\Core\Models\OAuthClient;
use Openbalans\Core\Models\OAuthCode;
use Openbalans\Core\Transaction;

/**
 * Runs every day (ADR-0021). A code is kept a day after it expired, so a second use is still recognised; a grant a
 * month after it ended, and one whose code was never exchanged a day after that code expired. Their connections stay, revoked, and the security log keeps what has to stay.
 */
final class CleanAgentGrants extends Command
{
    use CleansInPortions;

    private const int CODE_DAYS = 1;

    private const int GRANT_DAYS = 30;

    /** Long enough for a person to sign in and decide. */
    private const int CLIENT_HOURS = 24;

    protected $signature = 'openbalans:clean-agent-grants';

    protected $description = 'Remove old OAuth codes, clients that never got access, and grants that ended a month ago';

    public function handle(AgentConnections $connections): int
    {
        [$codes, $grants, $clients] = [Date::now()->subDays(self::CODE_DAYS), Date::now()->subDays(self::GRANT_DAYS), Date::now()->subHours(self::CLIENT_HOURS)];
        $this->inPortions(fn () => OAuthCode::query()->where('expires_at', '<=', $codes), fn (Builder $portion): mixed => $portion->delete());
        $unexchanged = Date::now()->subDays(self::CODE_DAYS)->subMinutes(AuthorizationCodes::MINUTES);
        $ended = fn () => AgentGrant::query()->where(fn (Builder $query): Builder => $query->where('revoked_at', '<=', $grants)->orWhere('refresh_expires_at', '<=', $grants)
            ->orWhere(fn (Builder $never): Builder => $never->whereNull('refresh_family_hash')->where('created_at', '<=', $unexchanged)));

        do {
            $portion = array_values(array_map(fn (AgentGrant $grant): int => $grant->id, $ended()->orderBy('id')->limit(self::PORTION)->get()->all()));
            Transaction::run(function () use ($portion, $connections): void {
                $connections->detach($portion);
                OAuthCode::query()->whereIn('agent_grant_id', $portion)->delete();
                AgentGrant::query()->whereKey($portion)->delete();
            });
        } while (count($portion) === self::PORTION);

        // A client goes a day after it registered, or once its last grant went above. The delete asks again, so a client
        // that just got a grant stays; one that gets it during the delete fails for its portion only, and goes tomorrow.
        $this->inPortions(fn () => OAuthClient::query()->where('created_at', '<=', $clients)
            ->whereNotIn('id', AgentGrant::query()->select('oauth_client_id')), function (Builder $portion): void {
                try {
                    $portion->delete();
                } catch (QueryException $exception) {
                    report($exception);
                }
            });

        return self::SUCCESS;
    }
}
