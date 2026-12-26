<?php

declare(strict_types=1);

namespace Openbalans\Core\Extensions;

use Illuminate\Support\Facades\App;
use Openbalans\Core\Actions\Administrations\AdministrationOutput;
use Openbalans\Core\Actions\Extensions\ExtensionDetails;
use Openbalans\Core\Actions\Extensions\ExtensionSummary;
use Openbalans\Core\Contracts\Actions\Changes;
use Openbalans\Core\Contracts\Extensions\Capability;
use Openbalans\Core\Members\CurrentUser;
use Openbalans\Core\Models\Administration;
use Openbalans\Core\Models\EnabledExtension;
use Openbalans\Core\Models\ExtensionAdministration;
use Openbalans\Core\Models\Installation;

/** Which extensions are installed and which are on. The state is read from the database every time (DATA-2). */
final readonly class Extensions
{
    /** What no extension ever does, whatever it declares. */
    public const array NEVER = ['people', 'rights', 'extensions'];

    public function __construct(private Manifest $manifest, private CurrentUser $user) {}

    /** @return array<string, Installed> */
    public function installed(): array
    {
        return $this->manifest->packages();
    }

    public function find(string $package): ?Installed
    {
        return $this->installed()[$package] ?? null;
    }

    /** Null when it is off. */
    public function activation(string $package): ?Activation
    {
        $row = EnabledExtension::query()->where('package', $package)->first();

        if (! $row instanceof EnabledExtension) {
            return null;
        }

        $administrations = ExtensionAdministration::query()->where('extension_id', $row->id)->orderBy('administration_id')->get()
            ->map(fn (ExtensionAdministration $chosen): int => $chosen->administration_id)->all();

        return new Activation($row->id, $row->version, $this->capabilities($row), $row->all_administrations, array_values($administrations));
    }

    public function isOn(string $package): bool
    {
        return EnabledExtension::query()->where('package', $package)->exists();
    }

    /**
     * What was approved, when it is on in this administration; otherwise null.
     *
     * @return list<Capability>|null
     */
    public function approvedIn(string $package, int $administration): ?array
    {
        $row = EnabledExtension::query()->where('package', $package)->first();
        $isOn = $row instanceof EnabledExtension && ($row->all_administrations
            || ExtensionAdministration::query()->where('extension_id', $row->id)->where('administration_id', $administration)->exists());

        return $isOn ? $this->capabilities($row) : null;
    }

    /**
     * The installed extensions that are on. Asks nothing of the database when none is installed.
     *
     * @return list<Installed>
     */
    public function enabled(): array
    {
        $installed = $this->installed();
        $enabled = $installed === [] ? [] : EnabledExtension::query()->whereIn('package', array_keys($installed))->pluck('package')->all();

        return array_values(array_filter($installed, fn (Installed $extension): bool => in_array($extension->package, $enabled, true)));
    }

    /**
     * Installed, or on and no longer installed.
     *
     * @return list<string>
     */
    public function packages(): array
    {
        $stored = EnabledExtension::query()->get()->map(fn (EnabledExtension $row): string => $row->package)->all();
        $packages = array_values(array_unique([...array_keys($this->installed()), ...$stored]));
        sort($packages);

        return $packages;
    }

    /**
     * Replaces how it was on before, if it was, with what it declares now.
     *
     * @param  list<int>  $administrations  empty for all, also those that come later
     */
    public function enable(Installed $extension, array $administrations): ?Activation
    {
        $before = $this->disable($extension->package);
        $row = EnabledExtension::query()->create([
            'package' => $extension->package,
            'version' => $extension->version,
            'capabilities' => implode(',', self::codes($extension->declaration->capabilities(), sorted: true)),
            'all_administrations' => $administrations === [],
            'enabled_by' => $this->user->find(),
        ]);

        foreach ($administrations as $administration) {
            ExtensionAdministration::query()->create(['extension_id' => $row->id, 'administration_id' => $administration]);
        }

        return $before;
    }

    /** Also when it is no longer installed. Tells how it was on before, if it was. */
    public function disable(string $package): ?Activation
    {
        Installation::lock();
        $before = $this->activation($package);

        if ($before instanceof Activation) {
            ExtensionAdministration::query()->where('extension_id', $before->id)->delete();
            EnabledExtension::query()->whereKey($before->id)->delete();
        }

        return $before;
    }

    /** Only what differs. */
    public function record(Changes $changes, ?Activation $before, ?Activation $after): void
    {
        $values = fn (?Activation $activation): array => [
            'enabled' => $activation instanceof Activation,
            'version' => $activation?->version,
            'capabilities' => $activation?->describeCapabilities(),
            'administrations' => $activation?->describeAdministrations(),
        ];
        [$old, $new] = [$values($before), $values($after)];

        foreach ($new as $field => $value) {
            if ($old[$field] !== $value) {
                $changes->changed($field, $old[$field], $value);
            }
        }
    }

    public function summarize(string $package): ExtensionSummary
    {
        $details = $this->describe($package) ?? $this->forgotten($package, '');

        return new ExtensionSummary(
            $package, $details->name, $details->description, $details->version, $details->vendor, $details->author,
            $details->isFromOpenbalans, $details->isInstalled, $details->isEnabled,
        );
    }

    /** Once it is off and no longer installed, only its package is left. */
    public function forgotten(string $package, string $version): ExtensionDetails
    {
        return new ExtensionDetails(
            $package, $package, '', $version, Installed::vendorOf($package), null, Installed::isOpenbalans($package), false, false,
            [], [...self::codes(Capability::cases()), ...self::NEVER], [], false, [],
        );
    }

    /**
     * What turning it on grants now, with what is new since the last approval. As codes that openbalans::extensions explains.
     * Null when it is neither installed nor on.
     */
    public function describe(string $package): ?ExtensionDetails
    {
        $extension = $this->find($package);
        $activation = $this->activation($package);

        if (! $extension instanceof Installed && ! $activation instanceof Activation) {
            return null;
        }

        $locale = App::getLocale();
        $may = $extension instanceof Installed ? self::codes($extension->declaration->capabilities(), sorted: true) : [];
        $new = $activation instanceof Activation ? array_values(array_diff($may, self::codes($activation->capabilities))) : [];
        $administrations = Administration::query()->whereKey($activation->administrations ?? [])->orderBy('id')->get()
            ->map(fn (Administration $administration): AdministrationOutput => new AdministrationOutput($administration->id, $administration->name))->all();

        return new ExtensionDetails(
            $package, $extension?->name($locale) ?? $package, $extension?->description($locale) ?? '', $extension->version ?? $activation->version ?? '',
            Installed::vendorOf($package), $extension?->author, Installed::isOpenbalans($package), $extension instanceof Installed, $activation instanceof Activation,
            $may, [...array_values(array_diff(self::codes(Capability::cases()), $may)), ...self::NEVER], $new,
            $activation->allAdministrations ?? false, array_values($administrations),
        );
    }

    /**
     * @param  list<Capability>  $capabilities
     * @return list<string>
     */
    public static function codes(array $capabilities, bool $sorted = false): array
    {
        $sorted = $sorted ? array_values(array_filter(Capability::cases(), fn (Capability $capability): bool => in_array($capability, $capabilities, true))) : $capabilities;

        return array_map(fn (Capability $capability): string => $capability->value, $sorted);
    }

    /** @return list<Capability> */
    private function capabilities(EnabledExtension $row): array
    {
        $codes = array_filter(explode(',', $row->capabilities), fn (string $code): bool => $code !== '');

        return array_values(array_filter(array_map(Capability::tryFrom(...), $codes)));
    }
}
