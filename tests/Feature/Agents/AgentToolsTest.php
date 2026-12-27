<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\NoInput;
use Openbalans\Core\Agents\AgentTools;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Scope;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Ledger\Actions\Accounts\ListAccounts;
use Openbalans\Core\Ledger\Actions\Entries\EntryStatus;
use Openbalans\Core\Ledger\Actions\Entries\ListEntriesInput;
use Openbalans\Core\Runner\Definition;
use Openbalans\Core\Runner\PlainData;
use Tests\Support\Actions\ActionClasses;
use Tests\Support\Actions\CreateNoteInput;
use Tests\Support\Actions\ListInput;
use Tests\Support\Agents\HasAgents;
use Tests\Support\Agents\Link\Extension;

pest()->use(HasAgents::class);

beforeEach(function (): void {
    $this->setUpAgents();
    $this->turnOn(self::LINK);
    $this->names = fn (string $token): array => array_column($this->toolsOf($token)->assertOk()->json('tools'), 'name');
});

it('offers an agent exactly the actions it may call now, with what they do in Dutch and English (MCP-1, AI-3)', function (): void {
    $reader = $this->connect($this->anna, label: 'Reader');
    $proposer = $this->connect($this->anna, propose: true);

    expect(($this->names)($reader->token))->toBe(['accounts.list', 'entries.list', 'entries.view', 'journals.list'])
        ->and(($this->names)($proposer->token))->toBe([
            'accounts.list', 'entries.delete_draft', 'entries.draft', 'entries.list', 'entries.update_draft', 'entries.view', 'journals.list',
        ])
        ->and($this->toolsOf($reader->token)->json())->toMatchArray(['administration' => $this->a->id, 'label' => 'Reader'])
        ->and($this->toolsOf($reader->token)->json('tools.0'))->toBe([
            'name' => 'accounts.list',
            'action' => ListAccounts::class,
            'permission' => 'read',
            'description' => ['nl' => __('openbalans::tools.accounts.list', locale: 'nl'), 'en' => __('openbalans::tools.accounts.list', locale: 'en')],
            'input' => ['type' => 'object', 'additionalProperties' => false],
        ]);
});

it('leaves out what the person or the extension may not do now (ADR-0007, ADR-0017)', function (): void {
    $connected = $this->connect($this->anna, propose: true);
    Extension::$capabilities = [Capability::Read];

    expect(($this->names)($connected->token))->toBe(['accounts.list', 'entries.list', 'entries.view', 'journals.list']);

    Extension::$capabilities = [Capability::Read, Capability::Propose];
    DB::table('memberships')->where('user_id', $this->anna->id)->update(['role' => 'viewer']);

    expect(($this->names)($connected->token))->toBe(['accounts.list', 'entries.list', 'entries.view', 'journals.list']);
});

it('has a description in Dutch and English for every tool (MCP-1)', function (): void {
    foreach (app(AgentTools::class)->actions() as $action) {
        $name = Definition::of($action)->operation->name;

        foreach (['nl', 'en'] as $locale) {
            expect(__("openbalans::tools.{$name}", locale: $locale))->not->toBe("openbalans::tools.{$name}", "{$name} has no description in {$locale}.");
        }
    }

    expect(__('openbalans::tools.accounts.list', locale: 'nl'))->not->toBe(__('openbalans::tools.accounts.list', locale: 'en'));
});

it('offers every action of the core that an agent could run, except the names of members (AI-3, MCP-6)', function (): void {
    $could = [];

    foreach (ActionClasses::in([dirname(__DIR__, 3).'/core/src']) as $action) {
        $operation = Definition::of($action)->operation;

        if ($operation->scope === Scope::Administration && in_array($operation->permission, [Permission::Read, Permission::Propose], true) && ! $operation->needsConfirmation && ! $operation->needsOwner) {
            $could[] = $operation->name;
        }
    }

    $offered = array_map(fn (string $action): string => Definition::of($action)->operation->name, app(AgentTools::class)->actions());
    sort($could);
    sort($offered);

    // The names of members are personal data, which an agent gets only once they can be shortened (MCP-6).
    expect(array_values(array_diff($could, $offered)))->toBe(['members.list'])
        ->and(array_values(array_diff($offered, $could)))->toBe([]);
});

it('describes the input of an action as JSON Schema (MCP-1)', function (): void {
    expect(PlainData::shape(CreateNoteInput::class))->toBe([
        'type' => 'object',
        'properties' => [
            'body' => ['type' => 'string', 'maxLength' => 20],
            'views' => ['type' => ['integer', 'null']],
            'urgent' => ['type' => 'boolean'],
            'color' => ['type' => 'string', 'enum' => ['red', 'blue']],
        ],
        'required' => ['body'],
        'additionalProperties' => false,
    ])->and(PlainData::shape(ListEntriesInput::class)['properties']['status'])->toBe([
        'type' => ['string', 'null'], 'enum' => [...array_column(EntryStatus::cases(), 'value'), null],
    ])->and(PlainData::shape(ListEntriesInput::class))->not->toHaveKey('required')
        ->and(json_encode(PlainData::shape(NoInput::class)))->toBe('{"type":"object","additionalProperties":false}')
        ->and(PlainData::shape(ListInput::class)['properties']['notes'])->toBe([
            'type' => 'array',
            'maxItems' => 3,
            'items' => [
                'type' => 'object',
                'properties' => ['id' => ['type' => 'integer'], 'body' => ['type' => 'string', 'maxLength' => 20]],
                'required' => ['id', 'body'],
                'additionalProperties' => false,
            ],
        ]);
});
