<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use Illuminate\Contracts\Support\DeferrableProvider;
use Illuminate\Support\ServiceProvider;

final class DeferredProvider extends ServiceProvider implements DeferrableProvider {}
