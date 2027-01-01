<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions\Agents;

use Openbalans\Core\Agents\AgentConnections;
use Openbalans\Core\Agents\OAuth\AgentGrants;
use Openbalans\Core\Agents\OAuth\AuthorizationCodes;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Actions\Operation;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Models\AgentGrant;
use SensitiveParameter;

/**
 * A code or refresh token that came a second time: somebody else may have it, so the whole grant goes, in the security
 * log with the address it came from (RFC 9700 section 4.14, AUD-1). Whoever sent it, because only one who has such a
 * token can ask this, and the token endpoint would revoke the grant for it anyway (ADR-0021).
 *
 * @implements Action<ReusedTokenInput, RevokedGrant>
 */
#[Operation('agents.revoke_reused', Permission::Manage, scope: Scope::Installation)]
final readonly class RevokeReusedGrant implements Action
{
    public function __construct(private AuthorizationCodes $codes, private AgentGrants $grants, private AgentConnections $connections) {}

    protected function handle(ReusedTokenInput $input, Changes $changes): RevokedGrant
    {
        $grant = $this->reusedIn($input->token) ?? throw new Refused(Refused::NOT_FOUND);
        $this->grants->revoke($grant);
        $this->connections->revokeGrant($grant->id);
        $changes->of('agent_grant', $grant->id)->changed('client', null, $grant->oauth_client_id)->changed('revoked', false, true);

        return new RevokedGrant($grant->id);
    }

    private function reusedIn(#[SensitiveParameter] string $token): ?AgentGrant
    {
        if (str_starts_with($token, 'obcode_')) {
            $code = $this->codes->find($token);

            return $code?->used_at === null ? null : $this->grants->active($code->agent_grant_id);
        }

        $found = $this->grants->forRefresh($token);

        return $found === null || $found[1] ? null : $found[0];
    }
}
