<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Symfony\Component\Console\Exception\InvalidOptionException;
use Tests\Support\Agents\HasAgents;

pest()->use(HasAgents::class);

beforeEach(function (): void {
    $this->setUpAgents();
});

it('connects an agent for an owner after a yes, and prints its token once (MCP-2)', function (): void {
    $this->artisan('openbalans:connect-agent', ['email' => 'anna@example.org', 'administration' => (string) $this->a->id, '--propose' => true, '--label' => 'Claude Code'])
        ->expectsOutputToContain('Anna (number '.$this->anna->id.')')
        ->expectsOutputToContain('May: read, propose')
        ->expectsConfirmation('Connect this agent?', 'yes')
        ->expectsOutputToContain('obagent_')
        ->assertSuccessful();

    $row = DB::table('agent_connections')->sole();
    $last = $this->securityLog()->last();

    expect([(int) $row->user_id, $row->label, $row->extension, (bool) $row->may_propose])->toBe([$this->anna->id, 'Claude Code', 'openbalans/mcp', true])
        ->and([$last->action, $last->requester, $last->on_behalf_of, $last->entry_point])->toBe(['agents.connect', 'system:command', "user:{$this->anna->id}", 'command']);
});

it('connects for another extension when asked, and has no option to post yet (ADR-0018)', function (): void {
    $this->artisan('openbalans:connect-agent', ['email' => 'anna@example.org', 'administration' => (string) $this->a->id, '--extension' => self::LINK, '--force' => true])->assertSuccessful();

    expect(DB::table('agent_connections')->value('extension'))->toBe(self::LINK)
        ->and(fn () => $this->artisan('openbalans:connect-agent', ['email' => 'anna@example.org', 'administration' => (string) $this->a->id, '--post' => true]))
        ->toThrow(InvalidOptionException::class);
});

it('changes nothing without a yes', function (): void {
    $this->artisan('openbalans:connect-agent', ['email' => 'anna@example.org', 'administration' => (string) $this->a->id])
        ->expectsConfirmation('Connect this agent?', 'no')
        ->assertFailed();

    expect(DB::table('agent_connections')->count())->toBe(0);
});

it('refuses proposing for somebody who is no owner, and an unknown address', function (): void {
    $this->artisan('openbalans:connect-agent', ['email' => 'bram@example.org', 'administration' => (string) $this->a->id, '--propose' => true, '--force' => true])
        ->expectsOutputToContain('owner_only')->assertFailed();
    $this->artisan('openbalans:connect-agent', ['email' => 'nobody@example.org', 'administration' => (string) $this->a->id, '--force' => true])
        ->expectsOutputToContain('not_found')->assertFailed();

    expect(DB::table('agent_connections')->count())->toBe(0);
});

it('disconnects an agent of a person', function (): void {
    $connected = $this->connect($this->anna);

    $this->artisan('openbalans:disconnect-agent', ['email' => 'anna@example.org', 'connection' => (string) $connected->id, '--force' => true])
        ->expectsOutputToContain('Invented agent')
        ->assertSuccessful();

    expect(DB::table('agent_connections')->value('revoked_at'))->not->toBeNull()
        ->and($this->securityLog()->last()->action)->toBe('agents.disconnect');
});

it('lists the agents of a person without a connection to disconnect', function (): void {
    $this->connect($this->anna, label: 'First agent');

    $this->artisan('openbalans:disconnect-agent', ['email' => 'anna@example.org'])
        ->expectsOutputToContain('First agent')
        ->assertFailed();

    expect(DB::table('agent_connections')->value('revoked_at'))->toBeNull();
});
