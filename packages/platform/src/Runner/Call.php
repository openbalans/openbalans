<?php

declare(strict_types=1);

namespace Openbalans\Platform\Runner;

use Carbon\CarbonImmutable;
use Openbalans\Contracts\Actions\Input;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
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
