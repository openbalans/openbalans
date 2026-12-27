<?php

declare(strict_types=1);

namespace Openbalans\Core\Agents;

use Illuminate\Support\Facades\Date;
use Openbalans\Core\Actions\Agents\AgentSummary;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Administrations\AcrossAdministrations;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\AgentConnection;
use SensitiveParameter;

/**
 * The only class that reaches agent connections (ADR-0018). They have no administration scope, because whoever presents
 * a token has none yet, so every method filters on the person or the administration itself, in AcrossAdministrations (ADR-0020).
 * Read again for every call.
 */
final readonly class AgentConnections
{
    private const string PREFIX = 'obagent_';

    public function __construct(private AcrossAdministrations $across) {}

    /** @return array{AgentConnection, string} the connection and its token, which is shown once and stored as a hash only */
    public function create(int $user, int $administration, string $label, string $extension, bool $propose): array
    {
        $token = self::PREFIX.bin2hex(random_bytes(32));
        $connection = $this->across->runFor($administration, fn (): AgentConnection => AgentConnection::query()->create([
            'user_id' => $user, 'administration_id' => $administration, 'label' => $label, 'token_hash' => hash('sha256', $token), 'extension' => $extension, 'may_propose' => $propose,
        ]));

        return [$connection, $token];
    }

    /** @return list<AgentConnection> those of this person that still work, the oldest first */
    public function of(int $user): array
    {
        return array_values($this->across->run(fn (): array => AgentConnection::query()->where('user_id', $user)->whereNull('revoked_at')->orderBy('id')->get()->all()));
    }

    /** One of this person that still works, locked; otherwise not_found, also when it is somebody else's. */
    public function lockOwn(int $user, int $connection): AgentConnection
    {
        $found = $this->across->run(fn (): ?AgentConnection => AgentConnection::query()->whereKey($connection)->where('user_id', $user)->whereNull('revoked_at')->lockForUpdate()->first());

        return $found instanceof AgentConnection ? $found : throw new Refused(Refused::NOT_FOUND);
    }

    public function revoke(AgentConnection $connection): void
    {
        $this->across->run(fn (): bool => $connection->update(['revoked_at' => Date::now()]));
    }

    /** Null for a token that is unknown, revoked, or for another extension. */
    public function find(#[SensitiveParameter] string $token, string $extension): ?AgentConnection
    {
        $hash = hash('sha256', $token);
        $connection = str_starts_with($token, self::PREFIX) && strlen($token) <= 100
            ? $this->across->run(fn (): ?AgentConnection => AgentConnection::query()->where('token_hash', $hash)->where('extension', $extension)->whereNull('revoked_at')->first())
            : null;

        // The index finds the row; the comparison itself takes the same time whatever differs.
        return $connection instanceof AgentConnection && hash_equals($connection->token_hash, $hash) ? $connection : null;
    }

    /** At most once a minute, so a busy agent does not write for every call. */
    public function touch(AgentConnection $connection): void
    {
        if ($connection->last_used_at === null || $connection->last_used_at->isBefore(Date::now()->subMinute())) {
            $this->across->run(fn (): bool => $connection->update(['last_used_at' => Date::now()]));
        }
    }

    /**
     * Posting comes with an action that submits for posting, which does not exist yet (ADR-0006).
     *
     * @return list<Permission>
     */
    public static function permissions(AgentConnection $connection): array
    {
        return [Permission::Read, ...($connection->may_propose ? [Permission::Propose] : [])];
    }

    public static function requester(AgentConnection $connection): Requester
    {
        return new Requester(RequesterKind::Ai, "agent-{$connection->id}", new Requester(RequesterKind::User, (string) $connection->user_id));
    }

    /**
     * What the connection behind this AI grants in this administration now. Empty for AI of another kind, another person,
     * administration or extension, and once revoked.
     *
     * @return list<Permission>
     */
    public function grants(Requester $requester, int $administration): array
    {
        $person = $requester->onBehalfOf?->user();

        if ($requester->kind !== RequesterKind::Ai || $person === null || preg_match('/^agent-([1-9]\d{0,17})$/D', $requester->id, $id) !== 1) {
            return [];
        }

        $connection = $this->across->runFor($administration, fn (): ?AgentConnection => AgentConnection::query()->whereKey((int) $id[1])->where('user_id', $person)->where('administration_id', $administration)
            ->where('extension', (string) $requester->extension)->whereNull('revoked_at')->first());

        return $connection instanceof AgentConnection ? self::permissions($connection) : [];
    }

    /**
     * @param  list<AgentConnection>  $connections
     * @return list<AgentSummary>
     */
    public function describe(array $connections): array
    {
        $names = Administration::query()->whereKey(array_map(fn (AgentConnection $connection): int => $connection->administration_id, $connections))->get()
            ->mapWithKeys(fn (Administration $administration): array => [$administration->id => $administration->name])->all();

        return array_map(fn (AgentConnection $connection): AgentSummary => new AgentSummary(
            $connection->id, $connection->administration_id, $names[$connection->administration_id] ?? '', $connection->label, $connection->extension,
            array_map(fn (Permission $permission): string => $permission->value, self::permissions($connection)),
            $connection->created_at->toIso8601ZuluString(), $connection->last_used_at?->toIso8601ZuluString(),
        ), $connections);
    }
}
