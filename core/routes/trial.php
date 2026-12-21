<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Openbalans\Core\Ui\DutchAmount;

// Throwaway page for the trial in ADR-0005, only in local and testing environments.
Route::middleware('web')->group(function (): void {
    $page = fn (Request $request, string $amount, string $result, int $status = 200): Response => response(
        view('openbalans::trial', ['amount' => $amount, 'result' => $result])->fragmentIf($request->hasHeader('HX-Request'), 'amount'),
        $status,
    );

    Route::get('/trial/scripts', fn (Request $request): Response => $page($request, '', ''));

    Route::post('/trial/scripts', function (Request $request) use ($page): Response {
        $amount = $request->input('amount', '0');
        $amount = is_string($amount) ? $amount : '';
        $cents = DutchAmount::toCents($amount);

        return $cents === null ? $page($request, $amount, 'invalid', 422) : $page($request, $amount, (string) $cents);
    });
});
