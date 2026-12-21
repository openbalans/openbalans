<?php

declare(strict_types=1);

namespace Openbalans\Core\Runner;

use Carbon\CarbonImmutable;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Contracts\Actions\Input;
use SensitiveParameter;

/** One request to run an action, with everything the log needs to know about it. */
final readonly class Call
{
    /**
     * @param  Input|array<mixed>  $input
     * @param  int|null  $administration  null when the caller entered none
     */
    public function __construct(
        public string $id,
        public Definition $definition,
        #[SensitiveParameter] public Input|array $input,
        public ?string $reason,
        public ?int $administration,
        public ?Requester $requester,
        public ?EntryPoint $entryPoint,
        public string $correlationId,
        public CarbonImmutable $at,
    ) {}
}
