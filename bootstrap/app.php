<?php

declare(strict_types=1);

use Illuminate\Foundation\Application;

// The core sets itself up in its service provider, so this stays an ordinary Laravel application (ADR-0015).
return Application::configure(basePath: dirname(__DIR__))
    ->withRouting()
    ->withMiddleware()
    ->withExceptions()
    ->create();
