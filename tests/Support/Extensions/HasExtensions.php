<?php

declare(strict_types=1);

namespace Tests\Support\Extensions;

use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Extensions\EnableExtension;
use Openbalans\Core\Actions\Extensions\ViewExtension;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Extensions\Manifest;
use Openbalans\Core\Models\User;
use Tests\Support\Installation\HasInstallation;

/** Invented extensions: a bank by Openbalans and a shop by another maker. Nothing is turned on. */
trait HasExtensions
{
    use HasInstallation;

    protected const string BANK = 'openbalans/example-bank';

    protected const string SHOP = 'acme/example-shop';

    protected function setUpExtensions(): void
    {
        $this->setUpInstallation();
        app()->instance(Manifest::class, new Manifest(__DIR__.'/installed.php'));
    }

    /**
     * With what the screen showed before.
     *
     * @param  array<mixed>  $input
     */
    protected function turnOn(string $package, array $input = ['allAdministrations' => true]): mixed
    {
        $seen = $this->askOutside($this->eva, ViewExtension::class, ['package' => $package])->may;

        return $this->askOutside($this->eva, EnableExtension::class, [
            'package' => $package, 'trustsMaker' => $package === self::SHOP, 'capabilities' => $this->seen($seen), ...$input,
        ]);
    }

    /**
     * @param  list<string>  $capabilities
     * @return list<array{capability: string}>
     */
    protected function seen(array $capabilities): array
    {
        return array_map(fn (string $capability): array => ['capability' => $capability], $capabilities);
    }

    /**
     * In administration A unless said otherwise, by a person through an extension.
     *
     * @param  class-string  $action
     * @param  array<mixed>  $input
     */
    protected function through(string $package, User $who, string $action, array $input, ?int $administration = null, ?string $reason = null): mixed
    {
        $requester = new Requester(RequesterKind::User, (string) $who->id, extension: $package);

        return app(Entrance::class)->enter(
            EntryPoint::Screen, $requester, $administration ?? $this->a->id, fn (): mixed => app(Runner::class)->run($action, $input, $reason),
        );
    }
}
