<?php

declare(strict_types=1);

namespace Openbalans\Core\Contracts\Actions;

/** Resolve it for every request or job, and never keep it in a singleton: it holds the requester and administration of one. */
interface Runner
{
    /**
     * @template TInput of Input
     * @template TOutput of Output
     *
     * @param  class-string<Action<TInput, TOutput>>  $action
     * @param  TInput|array<mixed>  $input  an array when it comes from outside
     * @return TOutput
     *
     * @throws Refused
     * @throws OutcomeUnknown
     */
    public function run(string $action, Input|array $input, ?string $reason = null): Output;
}
