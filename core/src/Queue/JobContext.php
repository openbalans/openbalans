<?php

declare(strict_types=1);

namespace Openbalans\Core\Queue;

use Closure;
use Illuminate\Contracts\Queue\Job;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Administrations\CurrentAdministration;
use Openbalans\Core\Models\SignIn;
use Openbalans\Core\SignIns\Visitor;
use Openbalans\Core\Trace;
use WeakMap;

/** Carries the administration, requester and correlation id from the dispatcher to the job (DATA-2, QUE-2). */
final class JobContext
{
    private const string KEY = 'openbalans';

    /** @var WeakMap<Job, array{array{?int, ?string, ?string, ?string, ?EntryPoint, ?string}, array{?string, ?string, ?SignIn}}> */
    private WeakMap $previous;

    public function __construct(private readonly CurrentAdministration $administration, private readonly Trace $trace, private readonly Visitor $visitor)
    {
        $this->previous = new WeakMap;
    }

    /** @return array<string, array<string, int|string|null>> */
    public function payload(): array
    {
        return [self::KEY => [
            'administration' => $this->administration->find(),
            'requester' => $this->trace->requester(),
            'on_behalf_of' => $this->trace->onBehalfOf(),
            'correlation' => $this->trace->correlationId(),
            'extension' => $this->trace->extension(),
        ]];
    }

    public function capture(): string
    {
        return json_encode($this->payload(), JSON_THROW_ON_ERROR);
    }

    public function enter(Job $job): void
    {
        $this->previous[$job] = [$this->snapshot(), $this->visitor->snapshot()];
        $this->restore($job->getRawBody());
    }

    /** A synchronous job gives its caller the previous context back; a worker had none. */
    public function leave(Job $job): void
    {
        [$context, $visitor] = $this->previous[$job] ?? [[null, null, null, null, null, null], [null, null, null]];
        $this->apply(...$context);
        $this->visitor->arrive(...$visitor);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function during(string $payload, Closure $callback): mixed
    {
        $previous = $this->snapshot();
        $visitor = $this->visitor->snapshot();
        $this->restore($payload);

        try {
            return $callback();
        } finally {
            $this->apply(...$previous);
            $this->visitor->arrive(...$visitor);
        }
    }

    /** @return array{?int, ?string, ?string, ?string, ?EntryPoint, ?string} */
    private function snapshot(): array
    {
        return [$this->administration->find(), ...$this->trace->snapshot()];
    }

    /** Without the visitor: a job has none, also when it runs inside the request (QUE-2). */
    private function restore(string $payload): void
    {
        $this->visitor->arrive(null, null);
        $payload = json_decode($payload, true);
        $context = is_array($payload) && is_array($payload[self::KEY] ?? null) ? $payload[self::KEY] : [];
        $administration = $context['administration'] ?? null;
        $requester = $context['requester'] ?? null;
        $correlation = $context['correlation'] ?? null;
        $onBehalfOf = $context['on_behalf_of'] ?? null;
        $extension = $context['extension'] ?? null;

        $this->apply(
            is_int($administration) ? $administration : null,
            is_string($requester) ? $requester : null,
            is_string($correlation) ? $correlation : null,
            is_string($onBehalfOf) ? $onBehalfOf : null,
            EntryPoint::Job,
            is_string($extension) ? $extension : null,
        );
    }

    private function apply(?int $administration, ?string $requester, ?string $correlation, ?string $onBehalfOf, ?EntryPoint $entryPoint, ?string $extension = null): void
    {
        $this->administration->set($administration);
        $this->trace->set($requester, $correlation, $onBehalfOf, $entryPoint, $extension);
    }
}
