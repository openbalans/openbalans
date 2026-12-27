<?php

declare(strict_types=1);

namespace Openbalans\Core\Http\Controllers;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Actions\Administrations\AdministrationSummary;
use Openbalans\Core\Actions\Administrations\ListAllAdministrations;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\EnableExtension;
use Openbalans\Core\Actions\Extensions\ExtensionDetails;
use Openbalans\Core\Actions\Extensions\ExtensionRefusal;
use Openbalans\Core\Actions\Extensions\ExtensionSummary;
use Openbalans\Core\Actions\Extensions\ListExtensions;
use Openbalans\Core\Actions\Extensions\ViewExtension;
use Openbalans\Core\Actions\Installation\ViewSecurityLog;
use Openbalans\Core\Contracts\Actions\Action;
use Openbalans\Core\Contracts\Actions\Input;
use Openbalans\Core\Contracts\Actions\Output;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Http\SecurityLogLines;
use Openbalans\Core\SignIns\Visitor;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The screens for whoever manages the installation (ADR-0017). Every other visitor finds nothing here. */
final readonly class AdminController
{
    /** What the screen can say about a refusal; anything else is a page that is not there. */
    private const array EXPLAINED = [
        ExtensionRefusal::UNTRUSTED_MAKER, ExtensionRefusal::CHOOSE_ADMINISTRATIONS, ExtensionRefusal::CAPABILITIES_CHANGED, Refused::NEEDS_FRESH_SIGN_IN, Refused::INVALID_INPUT,
    ];

    public function __construct(private Entrance $entrance, private Runner $runner, private Visitor $visitor, private SecurityLogLines $lines) {}

    public function overview(Request $request): Response|RedirectResponse
    {
        return $this->screen(function () use ($request): Response {
            $extensions = $this->run(ListExtensions::class, [])->extensions;

            return $this->page('overview', [
                'waiting' => array_values(array_filter($extensions, fn (ExtensionSummary $extension): bool => $extension->isInstalled && ! $extension->isEnabled)),
                'on' => count(array_filter($extensions, fn (ExtensionSummary $extension): bool => $extension->isEnabled)),
                'lines' => $this->lines->of($this->run(ViewSecurityLog::class, ['withoutReads' => true])),
                'enabled' => $request->session()->get('admin_enabled'),
            ]);
        });
    }

    public function showExtension(string $vendor, string $name): Response|RedirectResponse
    {
        return $this->screen(function () use ($vendor, $name): Response {
            $details = $this->details("{$vendor}/{$name}");
            $chosen = array_map(fn (AdministrationOutput $administration): int => $administration->administration, $details->administrations);
            // Only what is on now is chosen already, so nobody turns something on for all by accident.
            $for = match (true) {
                ! $details->isEnabled => null,
                $details->allAdministrations => 'all',
                default => 'chosen',
            };

            return $this->extensionPage($details, $for, $chosen);
        });
    }

    public function enableExtension(Request $request, string $vendor, string $name): Response|RedirectResponse
    {
        return $this->screen(function () use ($request, $vendor, $name): Response|RedirectResponse {
            $package = "{$vendor}/{$name}";
            $for = $request->input('for');
            $chosen = $for === 'chosen' ? $this->texts($request->input('administrations')) : [];

            try {
                if (! in_array($for, ['all', 'chosen'], true)) {
                    throw new Refused(Refused::INVALID_INPUT);
                }

                $details = $this->run(EnableExtension::class, [
                    'package' => $package,
                    'allAdministrations' => $for === 'all',
                    'administrations' => array_map(fn (string $id): array => ['administration' => $id], $chosen),
                    'trustsMaker' => $request->input('trusts_maker') === '1',
                    'capabilities' => array_map(fn (string $code): array => ['capability' => $code], $this->texts($request->input('capabilities'))),
                ]);
            } catch (Refused $refused) {
                if (! in_array($refused->refusal, self::EXPLAINED, true)) {
                    throw $refused;
                }

                return $this->extensionPage($this->details($package), in_array($for, ['all', 'chosen'], true) ? $for : null, array_map(intval(...), $chosen), $refused->refusal);
            }

            $request->session()->flash('admin_enabled', $details->name);

            return redirect()->route('admin');
        });
    }

    /**
     * @param  list<int>  $chosen
     */
    private function extensionPage(ExtensionDetails $details, ?string $for, array $chosen, ?string $refusal = null): Response
    {
        return $this->page('extension', [
            'extension' => $details, 'administrations' => $this->administrations(), 'for' => $for, 'chosen' => $chosen, 'refusal' => $refusal,
        ], $refusal === null ? 200 : 422);
    }

    private function details(string $package): ExtensionDetails
    {
        $details = $this->run(ViewExtension::class, ['package' => $package]);

        return $details->isInstalled ? $details : throw new Refused(Refused::NOT_FOUND);
    }

    /** @return list<AdministrationSummary> all of them, because the screen offers each */
    private function administrations(): array
    {
        $all = [];
        $after = null;

        do {
            $page = $this->run(ListAllAdministrations::class, ['after' => $after]);
            array_push($all, ...$page->administrations);
            $after = $page->next;
        } while ($after !== null);

        return $all;
    }

    /**
     * Signed in, or to the sign-in page as from the home page. A refusal it cannot explain is a page that is not there,
     * so whoever may not manage the installation learns nothing more.
     *
     * @param  Closure(): (Response|RedirectResponse)  $screen
     */
    private function screen(Closure $screen): Response|RedirectResponse
    {
        if ($this->visitor->signIn() === null) {
            return redirect()->route('sign_in');
        }

        try {
            return $screen();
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
    private function run(string $action, array $input): Output
    {
        return $this->entrance->enterInstallation(EntryPoint::Screen, $this->visitor->requester(), fn (): Output => $this->runner->run($action, $input));
    }

    /** @return list<string> the texts in a list from a form, which may hold anything */
    private function texts(mixed $values): array
    {
        return is_array($values) ? array_values(array_filter($values, is_string(...))) : [];
    }

    /**
     * Not stored by the browser, because it shows the security log.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(string $view, array $data, int $status = 200): Response
    {
        return response()->view("openbalans::admin.{$view}", $data, $status)->header('Cache-Control', 'no-store');
    }
}
