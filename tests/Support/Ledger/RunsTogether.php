<?php

declare(strict_types=1);

namespace Tests\Support\Ledger;

use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Members\Role;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Models\Administration;
use Openbalans\Platform\Models\User;
use Symfony\Component\Process\Process;
use Tests\Support\Members\CommitsChanges;
use Tests\Support\Members\MakesMembers;

/** Anna owns one administration, and works in it here and in another process. */
trait RunsTogether
{
    use CommitsChanges;
    use MakesMembers;

    protected Administration $administration;

    protected User $anna;

    private Process $process;

    private bool $hasWaited;

    protected function setUpTogether(): void
    {
        $this->administration = Administration::query()->create(['name' => 'Bakkerij A']);
        $this->anna = $this->person('Anna');
        $this->enroll($this->administration, $this->anna, Role::Owner);
    }

    /**
     * @param  class-string  $action
     * @param  array<string, mixed>  $input
     */
    protected function perform(string $action, array $input): mixed
    {
        return app(Entrance::class)->enter(
            EntryPoint::Screen, new Requester(RequesterKind::User, (string) $this->anna->id), $this->administration->id,
            fn (): mixed => app(Runner::class)->run($action, $input),
        );
    }

    /**
     * Call it inside a transaction: when it returns, the other process waits for that transaction.
     *
     * @param  class-string  $action
     * @param  array<string, mixed>  $input
     */
    protected function startOther(string $action, array $input): void
    {
        $this->process = new Process([
            PHP_BINARY, base_path('tests/Support/Members/run-action.php'), $action, $this->administration->id, $this->anna->id, json_encode($input),
        ], env: $this->databaseOfProcess, timeout: 20);
        $this->process->start();
        $this->process->waitUntil(fn (string $type, string $output): bool => str_contains($output, 'waiting'));

        // Only to catch a lock that does not hold; a lock that works always passes.
        for ($i = 0; $i < 30 && $this->process->isRunning(); $i++) {
            usleep(10_000);
        }

        $this->hasWaited = $this->process->isRunning();
    }

    protected function answerOfOther(): string
    {
        $this->process->wait();
        expect($this->hasWaited)->toBeTrue('The other process did not wait: '.$this->process->getCommandLine().$this->process->getOutput());

        return $this->process->getOutput().$this->process->getErrorOutput();
    }
}
