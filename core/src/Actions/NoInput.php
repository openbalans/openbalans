<?php

declare(strict_types=1);

namespace Openbalans\Core\Actions;

use Openbalans\Core\Contracts\Actions\Input;

/** For an action that needs nothing to be told. */
final readonly class NoInput implements Input {}
