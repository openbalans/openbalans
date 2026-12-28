<?php

declare(strict_types=1);

namespace Openbalans\Core\Ledger\Http;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Openbalans\Core\Actions\Administrations\ListMyAdministrations;
use Openbalans\Core\Actions\Administrations\MyAdministration;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Members\ListMembers;
use Openbalans\Core\Actions\Members\MemberOutput;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Permission;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Contracts\Money\Currency;
use Openbalans\Core\Ledger\Actions\Accounts\ListAccounts;
use Openbalans\Core\Ledger\Actions\Entries\DeleteDraftEntry;
use Openbalans\Core\Ledger\Actions\Entries\EntryOutput;
use Openbalans\Core\Ledger\Actions\Entries\GetEntry;
use Openbalans\Core\Ledger\Actions\Entries\ListEntries;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;
use Openbalans\Core\Ledger\Actions\Journals\JournalOutput;
use Openbalans\Core\Ledger\Actions\Journals\ListJournals;
use Openbalans\Core\SignIns\Visitor;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

use function array_column;
use function array_find;
use function array_map;
use function in_array;
use function is_string;
use function redirect;
use function response;

/**
 * The entries of one administration, and posting or deleting a draft (AI-1, MCP-3). Everything goes through the actions
 * (ARC-2); this class only reads the form and chooses the page. Who may not open the administration finds nothing here.
 */
final readonly class EntriesController
{
    public function __construct(private Entrance $entrance, private Runner $runner, private Visitor $visitor) {}

    public function index(Request $request, int $administration): Response|RedirectResponse
    {
        return $this->screen($administration, fn (MyAdministration $books): Response => $this->page($books, $request));
    }

    public function show(Request $request, int $administration, string $entry): Response|RedirectResponse
    {
        return $this->screen($administration, fn (MyAdministration $books): Response => $this->page($books, $request, $this->run($books, GetEntry::class, ['entry' => $entry])));
    }

    public function post(Request $request, int $administration, string $entry): Response|RedirectResponse
    {
        return $this->screen($administration, function (MyAdministration $books) use ($request, $entry): Response|RedirectResponse {
            try {
                // What the page showed, so a change since is refused (ADR-0006, ADR-0014).
                $posted = $this->run($books, PostEntry::class, ['entry' => $entry, 'seen' => $request->input('seen')]);
            } catch (Refused $refused) {
                return $this->refused($books, $request, $entry, $refused);
            }

            $request->session()->flash('entries_done', __('openbalans::entries.posted', ['number' => $posted->number]));

            return redirect()->route('entries.show', ['administration' => $books->administration, 'entry' => $posted->id]);
        });
    }

    public function delete(Request $request, int $administration, string $entry): Response|RedirectResponse
    {
        return $this->screen($administration, function (MyAdministration $books) use ($request, $entry): Response|RedirectResponse {
            try {
                $this->run($books, DeleteDraftEntry::class, ['entry' => $entry]);
            } catch (Refused $refused) {
                return $this->refused($books, $request, $entry, $refused);
            }

            $request->session()->flash('entries_done', __('openbalans::entries.deleted'));

            return redirect()->route('entries', ['administration' => $books->administration]);
        });
    }

    /** The page again with the reason in words, never an error page (UX-5). */
    private function refused(MyAdministration $books, Request $request, string $entry, Refused $refused): Response
    {
        if ($refused->refusal === Refused::NOT_FOUND) {
            throw $refused;
        }

        return $this->page($books, $request, $this->run($books, GetEntry::class, ['entry' => $entry]), $refused->refusal, $refused->refusal === Refused::FORBIDDEN ? 403 : 422);
    }

    /** Not stored by the browser, because it shows the books. */
    private function page(MyAdministration $books, Request $request, ?EntryOutput $entry = null, ?string $refusal = null, int $status = 200): Response
    {
        $after = $request->query('after');
        $list = $this->run($books, ListEntries::class, ['after' => is_string($after) ? $after : null]);
        $journals = array_column(array_map(fn (JournalOutput $journal): array => [$journal->id, $journal->name], $this->run($books, ListJournals::class, [])->journals), 1, 0);

        return response()->view('openbalans::entries.index', [
            'books' => $books, 'list' => $list, 'journals' => $journals, 'after' => is_string($after) ? $after : null, 'refusal' => $refusal,
            'may' => ['post' => $this->may($books, Permission::Post), 'delete' => $this->may($books, Permission::Propose)],
            'done' => $request->session()->get('entries_done'),
            ...($entry instanceof EntryOutput ? $this->detail($books, $entry, $journals, Currency::of($list->baseCurrency)) : ['view' => null, 'members' => []]),
        ], $status)->header('Cache-Control', 'no-store');
    }

    /**
     * @param  array<string, string>  $journals
     * @return array{view: EntryView, members: array<int, string>}
     */
    private function detail(MyAdministration $books, EntryOutput $entry, array $journals, Currency $base): array
    {
        $accounts = [];

        foreach ($this->run($books, ListAccounts::class, [])->accounts as $account) {
            $accounts[$account->id] = ['code' => $account->code, 'name' => $account->name];
        }

        $members = array_column(array_map(fn (MemberOutput $member): array => [$member->user, $member->name], $this->run($books, ListMembers::class, [])->members), 1, 0);

        return ['view' => EntryView::of($entry, $accounts, $journals, $base), 'members' => $members];
    }

    private function may(MyAdministration $books, Permission $permission): bool
    {
        return in_array($permission, $books->role->permissions(), true);
    }

    /**
     * Signed in, or to the sign-in page as from the home page. An administration that the person cannot open, and a refusal
     * that the page cannot explain, are a page that is not there (DATA-1).
     *
     * @param  Closure(MyAdministration): (Response|RedirectResponse)  $screen
     */
    private function screen(int $administration, Closure $screen): Response|RedirectResponse
    {
        if ($this->visitor->signIn() === null) {
            return redirect()->route('sign_in');
        }

        try {
            $mine = $this->entrance->enterInstallation(EntryPoint::Screen, $this->visitor->requester(), fn (): Output => $this->runner->run(ListMyAdministrations::class, []));
            $books = array_find($mine->administrations, fn (MyAdministration $books): bool => $books->administration === $administration) ?? throw new Refused(Refused::NOT_FOUND);

            return $screen($books);
        } catch (Refused $refused) {
            throw new NotFoundHttpException(message: $refused->getMessage(), previous: $refused);
        }
    }

    /**
     * @template TInput of Input
     * @template TOutput of Output
     *
     * @param  class-string<Action<TInput, TOutput>>  $action
     * @param  array<mixed>  $input
     * @return TOutput
     */
    private function run(MyAdministration $books, string $action, array $input): Output
    {
        return $this->entrance->enter(EntryPoint::Screen, $this->visitor->requester(), $books->administration, fn (): Output => $this->runner->run($action, $input));
    }
}
