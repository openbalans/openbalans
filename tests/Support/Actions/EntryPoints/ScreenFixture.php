<?php

declare(strict_types=1);

namespace Tests\Support\Actions\EntryPoints;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Openbalans\Platform\Actions\EntryPoint;

use function Pest\Laravel\post;

final class ScreenFixture implements EntryPointFixture
{
    public function entryPoint(): EntryPoint
    {
        return EntryPoint::Screen;
    }

    public function send(ProvenCall $call): array
    {
        Route::post('/fixtures/screen', fn (Request $request): array => $call->enter(
            EntryPoint::Screen, $request->array('input'), $request->input('reason'),
        ));

        return post('/fixtures/screen', $this->form(['input' => $call->input, 'reason' => $call->reason]))->assertOk()->json();
    }

    /**
     * What a browser sends: text only, an empty field for null, 1 or 0 for yes or no, and CRLF line ends.
     *
     * @param  array<mixed>  $values
     * @return array<mixed>
     */
    private function form(array $values): array
    {
        array_walk_recursive($values, function (mixed &$value): void {
            $value = is_string($value) ? str_replace("\n", "\r\n", $value) : $value ?? '';
        });
        parse_str(http_build_query($values), $form);

        return $form;
    }
}
