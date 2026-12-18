<?php

declare(strict_types=1);

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;

/** @return array<string, string> */
function messages(string $group, string $locale): array
{
    $messages = Arr::dot((array) Lang::get($group, [], $locale, false));

    return array_filter($messages, fn (mixed $message, string $key): bool => is_string($message) && ! str_starts_with($key, 'custom.'), ARRAY_FILTER_USE_BOTH);
}

/** @return list<string> */
function placeholders(string $message): array
{
    preg_match_all('/:([a-z]+)/i', $message, $matches);

    return array_values(array_unique(array_map(strtolower(...), $matches[1])));
}

it('translates every framework message into Dutch', function (string $group): void {
    $english = messages($group, 'en');
    $dutch = messages($group, 'nl');

    expect($english)->not->toBeEmpty()
        ->and(array_keys($dutch))->toEqualCanonicalizing(array_keys($english));

    foreach ($english as $key => $message) {
        expect(placeholders($dutch[$key]))->toEqualCanonicalizing(placeholders($message), "{$group}.{$key}");
    }
})->with(['auth', 'pagination', 'passwords', 'validation']);

it('shows validation errors in Dutch by default', function (): void {
    expect(Validator::make([], ['name' => 'required'])->errors()->first('name'))->toBe('Name is verplicht.');
});
