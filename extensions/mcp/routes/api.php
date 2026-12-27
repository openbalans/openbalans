<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Laravel\Mcp\Server\Middleware\AddWwwAuthenticateHeader;
use Laravel\Mcp\Server\Middleware\ReorderJsonAccept;
use Laravel\Mcp\Server\Middleware\ValidateMcpHeaders;
use Laravel\Mcp\Server\Middleware\ValidateOrigin;
use Openbalans\Mcp\Endpoint;
use Openbalans\Mcp\EnterAsAgent;

// The token comes before anything else is read from the request, so a stranger learns nothing but 401.
Route::post('/', Endpoint::class)->middleware([AddWwwAuthenticateHeader::class, ValidateOrigin::class, EnterAsAgent::class, ReorderJsonAccept::class, ValidateMcpHeaders::class]);
Route::match(['get', 'delete'], '/', [Endpoint::class, 'onlyPost'])->middleware(ValidateOrigin::class);
