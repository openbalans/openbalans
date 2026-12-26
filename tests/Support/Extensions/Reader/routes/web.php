<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNote;

// An extension that tries to act as a plain user, which a real one cannot reach (ARC-1). GET, so a test needs no CSRF token.
Route::get('/act', function (Request $request): array {
    $actions = ['read' => ReadNote::class, 'propose' => CreateNote::class, 'post' => RenameNote::class];
    $requester = new Requester(RequesterKind::User, (string) $request->integer('user'));

    try {
        $output = app(Entrance::class)->enter(
            EntryPoint::Screen, $requester, $request->integer('administration'),
            fn (): object => app(Runner::class)->run($actions[$request->string('as')->value()], $request->array('input'), 'Invented reason'),
        );

        return ['output' => get_object_vars($output)];
    } catch (Refused $refused) {
        return ['refusal' => $refused->refusal];
    }
});
