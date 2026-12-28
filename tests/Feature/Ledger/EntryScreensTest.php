<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Ledger\Actions\Entries\DraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\UpdateDraftEntry;
use Openbalans\Core\Models\User;
use Openbalans\Core\Runner\Permissions;
use Openbalans\Core\SignIns\Visitor;
use Tests\Support\Ledger\KeepsEntries;
use Tests\Support\SignIns\MakesSignInMethods;
use Tests\TestCase;

use function Pest\Laravel\withoutVite;

pest()->use(KeepsEntries::class, MakesSignInMethods::class);

beforeEach(function (): void {
    $this->setUpEntries();
    $this->travelTo('2026-12-19 12:00:00 UTC');
    $this->useCheapHashes();
    withoutVite();
    config(['app.url' => 'http://localhost', 'session.driver' => 'database']);
    // Every request starts like one to a real server, which remembers nothing of the one before, as in HasSignIns.
    $this->browse = function (?string $session = null): TestCase {
        $this->defaultCookies = [];
        app('session')->forgetDrivers();
        array_map(app()->forgetInstance(...), ['session.store', Visitor::class, StartSession::class]);
        array_map(fn (Route $route) => $route->flushController(), app('router')->getRoutes()->getRoutes());

        return $session === null ? $this : $this->withCookie(config('session.cookie'), $session);
    };
    $this->as = function (User $who): TestCase {
        $this->giveMethod($who);
        $session = ($this->browse)()->post('/sign-in/password', ['email' => $who->email, 'password' => self::PASSWORD, 'code' => $this->code()], ['HX-Request' => 'true'])
            ->assertNoContent()->getCookie(config('session.cookie'))->getValue();

        return ($this->browse)($session);
    };
    $this->list = fn (string $query = ''): string => "/administrations/{$this->a->id}/entries{$query}";
    $this->url = fn (EntryOutput|string $entry, string $then = ''): string => "/administrations/{$this->a->id}/entries/".(is_string($entry) ? $entry : $entry->id).$then;
    $this->proposal = function (array $values = []): EntryOutput {
        $this->grant(Permission::Propose);
        $ai = new Requester(RequesterKind::Ai, 'agent-1', new Requester(RequesterKind::User, (string) $this->bram->id));
        $draft = $this->act(DraftEntry::class, $this->entryInput(['description' => 'Contante verkoop', ...$values]), entryPoint: EntryPoint::Mcp, requester: $ai);
        app()->forgetInstance(Permissions::class);

        return $draft;
    };
    $this->status = fn (EntryOutput $entry): ?string => DB::table('journal_entries')->where('uuid', $entry->id)->value('status');
    // The page keeps a currency sign and its figure together with a non-breaking space (U10).
    $this->nb = fn (string $text): string => str_replace(['€ ', '− €', 'USD '], ["€\u{a0}", "−\u{a0}€", "USD\u{a0}"], $text);
    $this->logged = fn (string $action): ?string => DB::table('action_log')->where('action', $action)->orderByDesc('id')->value('result');
});

it('sends a visitor who is not signed in to the sign-in page', function (string $method, string $then): void {
    $entry = $this->draft();

    $this->call($method, $then === 'list' ? ($this->list)() : ($this->url)($entry, $then))->assertRedirect('/sign-in');

    expect(($this->status)($entry))->toBe('draft');
})->with([['GET', 'list'], ['GET', ''], ['POST', '/post'], ['POST', '/delete']]);

it('is not there for somebody outside the administration (DATA-1)', function (): void {
    $this->setUpLedgerOf($this->b);
    $ofB = $this->draft(administration: $this->b->id);
    $eva = ($this->as)($this->person('Eva'));

    $eva->get(($this->list)())->assertNotFound();
    $eva->get(($this->url)($this->draft()))->assertNotFound();

    $bram = ($this->as)($this->bram);
    $bram->get(($this->url)($ofB))->assertNotFound();
    $bram->post(($this->url)($ofB, '/post'), ['seen' => $ofB->fingerprint])->assertNotFound();
    $bram->post(($this->url)($ofB, '/delete'))->assertNotFound();
    $bram->get(($this->list)("?after={$ofB->id}"))->assertNotFound();
    $bram->get("/administrations/{$this->b->id}/entries/{$ofB->id}")->assertOk()->assertSee('Kantoorkosten');

    expect(DB::table('journal_entries')->where('uuid', $ofB->id)->value('status'))->toBe('draft');
});

it('has no page for an id outside the pattern', function (string $url): void {
    ($this->as)($this->bram)->get($url)->assertNotFound();
})->with(['/administrations/x/entries', '/administrations/1/entries/../../admin', '/administrations/1/entries/not-an-id', '/administrations/9999999999999999999/entries']);

it('lists the newest first, with the state in word, shape and amount (UX-4, DS-6)', function (): void {
    $this->posted(['description' => 'Huur december', 'entryDate' => '2026-12-01']);
    ($this->proposal)(['entryDate' => '2026-12-16']);
    $this->draft(['description' => 'Vazen en lint', 'entryDate' => '2026-12-18']);

    $page = ($this->as)($this->anna)->get(($this->list)())->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $page->assertSeeInOrder(array_map($this->nb, ['Bakkerij A', 'Boekingen', '18 dec', 'Vazen en lint', 'Memoriaal', 'Concept', '€ 102,25',
        '16 dec', 'Contante verkoop', 'Voorstel', '1 dec', 'Huur december', 'Definitief', '2026-MEM-00001']))
        // No filters: they are on no approved board (DS-0).
        ->assertDontSee('?status=', false)->assertDontSee('Concepten')
        ->assertSee('class="ob-entry-row ob-state-draft"', false)->assertSee('class="ob-entry-row ob-state-proposal"', false)->assertSee('class="ob-entry-row ob-state-final"', false)
        ->assertSee('href="'.route('entries', ['administration' => $this->a->id]).'" aria-current="page"', false);
});

it('goes to the next page', function (): void {
    foreach (range(1, 51) as $number) {
        $this->draft(['description' => "Boeking {$number}", 'lines' => []]);
    }
    $dina = ($this->as)($this->dina);

    $first = $dina->get(($this->list)())->assertOk()->assertSee('<b>Boeking 51</b>', false)->assertDontSee('<b>Boeking 1</b>', false);
    preg_match('~href="([^"]+)" rel="next"~', (string) $first->getContent(), $next);

    expect(html_entity_decode($next[1]))->toContain('after=');
    $dina->get(html_entity_decode($next[1]))->assertOk()->assertSee('<b>Boeking 1</b>', false)->assertDontSee('<b>Boeking 2</b>', false)->assertDontSee('rel="next"', false);
});

it('shows text from an agent as text, never as markup (AI-5, SEC-6)', function (): void {
    $entry = ($this->proposal)(['description' => '<img src=x onerror=alert(1)>']);
    $page = ($this->as)($this->bram)->get(($this->url)($entry))->assertOk();

    $page->assertDontSee('<img src=x', false)
        ->assertSee('<title>&lt;img src=x onerror=alert(1)&gt; - Boekingen', false)
        ->assertSee('<b>&lt;img src=x onerror=alert(1)&gt;</b>', false)
        ->assertSee('<h1 id="entry-title">&lt;img src=x onerror=alert(1)&gt;</h1>', false);
});

it('shows and confirms every figure that posting binds: foreign amounts, rates and line texts (AI-1, ADR-0006)', function (): void {
    $entry = $this->draft(['lines' => [
        [...$this->foreign('4500', 1070, 1000), 'description' => 'Licentie verzonnen'],
        $this->foreign('1600', -1070, -1000),
    ]]);

    $page = ($this->as)($this->bram)->get(($this->url)($entry))->assertOk();
    $line = ['4500', 'Licentie verzonnen', 'USD 10,70', 'koers 1 EUR = 1,07 USD', '15 januari 2026', 'ecb'];

    $page->assertSeeInOrder(array_map($this->nb, ['<details', ...$line, '</details>', 'Definitief boeken van € 10,00?', ...$line, 'Ja, definitief boeken']), false);
});

it('shows the rate of lines with only a base amount too, without an amount of their own (AI-1)', function (): void {
    $rate = ['rate' => '1.0555', 'rateBasis' => 'foreign_per_base', 'rateDate' => '2026-12-31', 'rateSource' => 'ecb'];
    $base = fn (string $account, int $amount, string $kind): array => ['account' => $this->accountId($account), 'amount' => 0, 'baseAmount' => $amount, 'currency' => 'USD', 'kind' => $kind, ...$rate];
    $entry = $this->draft(['lines' => [$base('1690', 1154, 'revaluation'), $base('9100', -1154, 'exchange_difference')]]);

    $page = ($this->as)($this->bram)->get(($this->url)($entry))->assertOk();
    $lines = ['1690', 'koers 1 EUR = 1,0555 USD, 31 december 2026, ecb', '9100', 'koers 1 EUR = 1,0555 USD, 31 december 2026, ecb'];

    $page->assertSeeInOrder(['<details', ...$lines, '</details>', 'Definitief boeken van', ...$lines, 'Ja, definitief boeken'], false)
        ->assertDontSee(($this->nb)('USD 0,00'))->assertDontSee(($this->nb)('USD 11,54'));
});

it('explains an empty list and offers no first step that does not exist yet (UX-7)', function (): void {
    ($this->as)($this->anna)->get(($this->list)())->assertOk()->assertSee('Nog geen boekingen')->assertDontSee('Nieuwe boeking');
});

it('says first what an entry is in plain words, and shows debit and credit only when asked (UX-2)', function (): void {
    $entry = $this->draft();

    $page = ($this->as)($this->anna)->get(($this->url)($entry))->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    $page->assertSeeInOrder(array_map($this->nb, ['Concept', 'Nog geen nummer', 'Kantoorkosten', 'Memoriaal', '15 januari 2026', '€ 102,25',
        'Wat is dit?', 'Kantoorkosten', '€ 84,50', 'Voorbelasting', '€ 17,75', 'Crediteuren', '€ 102,25',
        '<details', 'Toon boeking', 'Verberg boeking', 'Rekening', 'Debet', 'Credit', '4500', '84,50', '1520', '17,75', '1600', '102,25', 'Totaal', '102,25', '102,25', '</details>',
        'Waar komt dit vandaan?', 'Met de hand', 'In de app', 'Geschiedenis', 'Concept gemaakt', 'Door Bram']), false)
        // The header says it already (U7).
        ->assertDontSee('Een boeking in')
        // A section, because on a phone it is the page itself; with a way to it past the list on a large screen (U14, U15).
        ->assertSee('<section class="ob-books-panel" id="entry" tabindex="-1" aria-labelledby="entry-title">', false)
        ->assertSee('<a class="ob-skip" href="#entry">Naar de boeking</a>', false);
    // Both lists of the page: beside the detail on a large screen.
    $page->assertSee('class="ob-entry-row ob-state-draft" aria-current="true"', false);
});

it('marks what an agent proposed, with Goedkeuren and Afwijzen (AI-1, UX-4)', function (): void {
    $proposal = ($this->proposal)();

    ($this->as)($this->bram)->get(($this->url)($proposal))->assertOk()
        ->assertSeeInOrder(['ob-entry ob-state-proposal', 'Voorstel', 'Nog geen nummer', 'Contante verkoop', 'Jij beslist.', 'Je gekoppelde assistent zette dit klaar.',
            'Via je assistent', 'Namens', 'Bram', 'Goedkeuren', 'Afwijzen'], false)
        ->assertDontSee('Definitief boeken</button>', false);
});

it('never offers to change a final entry, nor a reversal that does not exist yet (LED-2)', function (): void {
    $entry = $this->posted();

    ($this->as)($this->bram)->get(($this->url)($entry))->assertOk()
        ->assertSeeInOrder(['ob-entry ob-state-final', 'Definitief', '2026-MEM-00001', 'Kantoorkosten', 'Definitief gemaakt, nummer 2026-MEM-00001', ', door Bram', 'Deze boeking staat vast.'], false)
        ->assertDontSee('Wijzigen')->assertDontSee('Goedkeuren')->assertDontSee('weggooien')->assertDontSee('Tegenboeken</', false)
        ->assertDontSee('/post"', false)->assertDontSee('/delete"', false);
});

it('confirms with the amount and the consequence, and posts only what the page showed (UX-6, AI-1)', function (): void {
    $entry = $this->draft();
    $bram = ($this->as)($this->bram);

    $bram->get(($this->url)($entry))->assertOk()
        ->assertSeeInOrder(array_map($this->nb, ['Definitief boeken', 'Definitief boeken van € 102,25?', 'Daarna kun je deze boeking niet meer wijzigen, alleen tegenboeken.',
            'name="seen" value="'.$entry->fingerprint.'"', 'Ja, definitief boeken', 'popovertargetaction="hide" autofocus>Annuleren']), false);

    $bram->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertRedirect(($this->url)($entry));
    $bram->get(($this->url)($entry))->assertOk()->assertSee('<title>Geboekt met nummer 2026-MEM-00001. - Kantoorkosten', false)
        ->assertSee('<p class="ob-books-done" role="status" tabindex="-1" autofocus>Geboekt met nummer 2026-MEM-00001.</p>', false)->assertSee('ob-entry ob-state-final', false);

    expect(($this->status)($entry))->toBe('final')
        ->and(DB::table('action_log')->where('action', 'entries.post')->sole())->toMatchObject(['result' => 'succeeded', 'entry_point' => 'screen', 'requester' => "user:{$this->bram->id}"]);
});

it('approves a proposal as the person on the screen (AI-1)', function (): void {
    $proposal = ($this->proposal)();
    $anna = ($this->as)($this->anna);

    $anna->get(($this->url)($proposal))->assertSee(($this->nb)('Goedkeuren en definitief boeken van € 102,25?'));
    $anna->post(($this->url)($proposal, '/post'), ['seen' => $proposal->fingerprint])->assertRedirect(($this->url)($proposal));

    expect(DB::table('journal_entries')->where('uuid', $proposal->id)->first(['status', 'approved_by', 'proposed_by']))
        ->toMatchObject(['status' => 'final', 'approved_by' => "user:{$this->anna->id}", 'proposed_by' => 'ai:agent-1']);
});

it('refuses to post a draft that changed since the page showed it, and says so', function (): void {
    $entry = $this->draft();
    $bram = ($this->as)($this->bram);
    $this->ask($this->bram, UpdateDraftEntry::class, ['entry' => $entry->id, ...$this->entryInput(['description' => 'Anders'])]);

    $bram->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertUnprocessable()
        ->assertSee('Deze boeking is veranderd sinds je haar zag.')->assertSee('Er is niets geboekt. Je cijfers zijn niet veranderd.')->assertSee('Anders');
    $bram->post(($this->url)($entry, '/post'), [])->assertUnprocessable()->assertSee('Er is niets geboekt.');

    expect(($this->status)($entry))->toBe('draft');
});

it('explains an entry out of balance and keeps its button off (UX-5)', function (): void {
    $entry = $this->draft(['lines' => [$this->euro('4500', 8450), $this->euro('1520', 1775), $this->euro('1600', -10234)]]);
    $bram = ($this->as)($this->bram);

    $bram->get(($this->url)($entry))->assertOk()
        ->assertSeeInOrder(array_map($this->nb, ['role="alert"', 'De bedragen tellen niet op', 'Er is € 0,09 verschil.',
            'Deze boeking telt nog niet mee. Je cijfers zijn niet veranderd.', 'Gooi het concept weg, of vraag je boekhouder het te verbeteren.',
            '<details', 'Totaal', '102,25', '102,34', '</details>',
            'id="unbalanced"', '✕', 'De bedragen tellen niet op: er is € 0,09 verschil.', 'Definitief boeken kan pas als alles klopt.', 'disabled aria-describedby="unbalanced"']), false)
        // Debit and credit only inside the disclosure (UX-2).
        ->assertDontSee('Debet en credit')->assertDontSee('Debet is');
    $bram->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertUnprocessable()->assertSee('De boeking is niet in evenwicht.')->assertDontSee('Exception');

    expect(($this->status)($entry))->toBe('draft');
});

it('marks a draft whose amounts do not add up in the list, in plain words (LED-1, UX-2)', function (): void {
    $this->draft(['description' => 'Klopt']);
    $this->draft(['description' => 'Verschil', 'lines' => [$this->euro('4500', 1), $this->euro('1600', -9)]]);

    $page = ($this->as)($this->bram)->get(($this->list)())->assertOk()
        ->assertSeeInOrder(['Verschil', 'Telt niet op', 'Klopt'])->assertDontSee('Debet');

    expect(substr_count($page->getContent(), 'Telt niet op'))->toBe(1);
});

it('explains a draft with too few lines', function (): void {
    ($this->as)($this->bram)->get(($this->url)($this->draft(['lines' => [$this->euro('4500', 100)]])))->assertOk()
        ->assertSee('Een boeking heeft minstens twee regels.')->assertSee('disabled aria-describedby="unbalanced"', false)
        ->assertSeeInOrder(['id="unbalanced"', 'Deze boeking is nog niet compleet.', 'disabled'], false);
});

it('explains a currency exchange that does not end at zero in plain words, above the button too (LED-1)', function (): void {
    $page = ($this->as)($this->bram)->get(($this->url)($this->draft(['lines' => [$this->euro('1190', 100), $this->euro('1000', -100)]])))->assertOk();

    $page->assertSeeInOrder(['role="alert"', 'De omrekening naar euro klopt niet precies', 'id="unbalanced"', 'De omrekening naar euro klopt niet precies.', 'disabled'], false)
        ->assertDontSee('Deze boeking is nog niet compleet')->assertDontSee('De valutawissel komt niet op nul uit');
});

it('returns to the same page of the list when an entry closes', function (): void {
    $older = $this->draft();
    $entry = $this->draft();
    $after = '?after='.$older->id;

    ($this->as)($this->bram)->get(($this->url)($entry, $after))->assertOk()
        ->assertSee('class="ob-entry-close" href="'.route('entries', ['administration' => $this->a->id, 'after' => $older->id]).'"', false)
        ->assertSee('class="ob-books-back" href="'.route('entries', ['administration' => $this->a->id, 'after' => $older->id]).'"', false);
});

it('keeps posting and deleting from whoever may only read, and posting from whoever may only propose (API-2)', function (): void {
    $entry = $this->draft();
    $dina = ($this->as)($this->dina);

    $dina->get(($this->url)($entry))->assertOk()->assertDontSee('/post"', false)->assertDontSee('/delete"', false);
    $dina->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertForbidden()->assertSee('Dit mag je niet in deze administratie.');
    $dina->post(($this->url)($entry, '/delete'))->assertForbidden();

    $cas = ($this->as)($this->cas);
    $cas->get(($this->url)($entry))->assertOk()->assertDontSee('/post"', false)->assertSee('/delete"', false);
    $cas->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertForbidden();

    expect(($this->status)($entry))->toBe('draft')->and(($this->logged)('entries.post'))->toBe('refused');
});

it('deletes a draft after asking, and logs what it held (UX-6, AUD-1)', function (): void {
    $entry = $this->draft();
    $bram = ($this->as)($this->bram);

    $bram->get(($this->url)($entry))->assertSeeInOrder(array_map($this->nb, ['Concept weggooien', 'Concept weggooien?', 'Het concept van € 102,25 verdwijnt. Je cijfers veranderen niet.', 'Ja, weggooien']), false);
    $bram->post(($this->url)($entry, '/delete'))->assertRedirect(($this->list)());
    $bram->get(($this->list)())->assertOk()->assertSee('Concept weggegooid.')->assertDontSee('<b>Kantoorkosten</b>', false);

    expect(($this->status)($entry))->toBeNull()
        ->and(DB::table('action_log')->where('action', 'entries.delete_draft')->sole())->toMatchObject(['result' => 'succeeded', 'entry_point' => 'screen']);
});

it('rejects a proposal by deleting it', function (): void {
    $proposal = ($this->proposal)();
    $bram = ($this->as)($this->bram);

    $bram->get(($this->url)($proposal))->assertSeeInOrder(array_map($this->nb, ['Voorstel afwijzen?', 'Het voorstel van € 102,25 verdwijnt. Je cijfers veranderen niet.', 'Ja, afwijzen']), false);
    $bram->post(($this->url)($proposal, '/delete'))->assertRedirect(($this->list)());

    expect(($this->status)($proposal))->toBeNull();
});

it('refuses to delete a final entry with words, not an error page', function (): void {
    $entry = $this->posted();

    ($this->as)($this->bram)->post(($this->url)($entry, '/delete'))->assertUnprocessable()->assertSee('Deze boeking is definitief en verandert niet meer.');

    expect(($this->status)($entry))->toBe('final');
});

it('names the source in words, never as a raw code (C8)', function (): void {
    $entry = $this->draft(['sourceType' => 'bank_statement', 'sourceId' => 'tx-verzonnen-7', 'sourceVersion' => '1', 'sourcePart' => '1']);

    ($this->as)($this->bram)->get(($this->url)($entry))->assertOk()
        ->assertSeeInOrder(['Waar komt dit vandaan?', 'Bron', 'Een andere bron', 'Ingevoerd', 'In de app'])
        ->assertDontSee('bank_statement')->assertDontSee('tx-verzonnen-7');
});

it('slows down whoever posts or deletes too often (S3)', function (): void {
    $entry = $this->posted();
    $bram = ($this->as)($this->bram);

    foreach (range(1, 30) as $try) {
        $bram->post(($this->url)($entry, '/delete'))->assertUnprocessable();
    }

    $bram->post(($this->url)($entry, '/delete'))->assertTooManyRequests();
    $bram->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertTooManyRequests();
    // Another person is not slowed down by it.
    ($this->as)($this->anna)->post(($this->url)($entry, '/delete'))->assertUnprocessable();
});

it('refuses a form without the token of the page (SEC-6)', function (): void {
    $entry = $this->draft();
    $bram = ($this->as)($this->bram);
    // Laravel skips the check in the testing environment.
    app()->detectEnvironment(fn (): string => 'local');

    $bram->post(($this->url)($entry, '/post'), ['seen' => $entry->fingerprint])->assertStatus(419);
    $bram->post(($this->url)($entry, '/delete'))->assertStatus(419);

    expect(($this->status)($entry))->toBe('draft');
});

it('leads from the signed-in page to the entries of every administration the person can open', function (): void {
    ($this->as)($this->bram)->get('/')->assertOk()
        ->assertSee('href="'.route('entries', ['administration' => $this->a->id]).'"', false)
        ->assertSee('href="'.route('entries', ['administration' => $this->b->id]).'"', false)
        ->assertSeeInOrder(['Bakkerij A', 'Garage B']);
    ($this->as)($this->person('Eva'))->get('/')->assertOk()->assertSee('Je hebt nog geen administratie.');
});

it('speaks English too', function (): void {
    app()->setLocale('en');
    $entry = $this->draft();

    ($this->as)($this->bram)->get(($this->url)($entry))->assertOk()
        ->assertSee('Entries')->assertSee('What is this?')->assertSee('€102.25')->assertSee('By Bram')->assertSee('Show entry')->assertDontSee('openbalans::');
});

it('has every text in both languages', function (): void {
    expect(array_keys(Arr::dot(require base_path('core/lang/en/entries.php'))))->toBe(array_keys(Arr::dot(require base_path('core/lang/nl/entries.php'))));
});
