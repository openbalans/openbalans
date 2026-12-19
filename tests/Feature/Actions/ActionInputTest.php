<?php

declare(strict_types=1);

use Openbalans\Contracts\Actions\Input;
use Openbalans\Contracts\Actions\Permission;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;
use Openbalans\Platform\Runner\InputReader;
use Openbalans\Platform\Trace;
use Tests\Support\Actions\ActsOnNotes;
use Tests\Support\Actions\Color;
use Tests\Support\Actions\CreateNote;
use Tests\Support\Actions\CreateNoteInput;
use Tests\Support\Actions\NoInput;
use Tests\Support\Actions\ReadNote;
use Tests\Support\Actions\RenameNoteInput;

pest()->use(ActsOnNotes::class);

it('refuses wrong input, naming every field (API-4)', function (array $input, array $fields): void {
    $this->grant(Permission::Propose);
    $refused = $this->refusal(fn () => $this->act(CreateNote::class, $input));

    expect($refused->refusal)->toBe(Refused::INVALID_INPUT)->and($refused->fields)->toBe($fields)
        ->and($this->logged()->sole()->refusal)->toBe('invalid_input');
})->with([
    'missing' => [[], ['body' => 'required']],
    'null' => [['body' => null], ['body' => 'required']],
    'empty' => [['body' => ''], ['body' => 'required']],
    'blank' => [['body' => " \t\u{00a0}"], ['body' => 'required']],
    'too long' => [['body' => str_repeat('é', 21)], ['body' => 'too_long']],
    'too long in UTF-16' => [['body' => str_repeat('😀', 11)], ['body' => 'too_long']],
    'not text' => [['body' => 5], ['body' => 'wrong_type']],
    'list' => [['body' => ['x']], ['body' => 'wrong_type']],
    'broken UTF-8' => [['body' => "a\xff"], ['body' => 'invalid']],
    'control character' => [['body' => "a\0b"], ['body' => 'invalid']],
    'unknown field' => [['body' => 'x', 'administration_id' => 2], ['administration_id' => 'unknown']],
    'unknown list item' => [['body' => 'x', 'y'], ['0' => 'unknown']],
    'fraction' => [['body' => 'x', 'views' => 5.0], ['views' => 'wrong_type']],
    'number with a leading zero' => [['body' => 'x', 'views' => '05'], ['views' => 'wrong_type']],
    'number that does not fit' => [['body' => 'x', 'views' => '9223372036854775808'], ['views' => 'wrong_type']],
    'not a yes or no' => [['body' => 'x', 'urgent' => 'yes'], ['urgent' => 'wrong_type']],
    'empty yes or no' => [['body' => 'x', 'urgent' => ''], ['urgent' => 'required']],
    'unknown option' => [['body' => 'x', 'color' => 'green'], ['color' => 'invalid']],
    'option of another type' => [['body' => 'x', 'color' => ['red']], ['color' => 'wrong_type']],
    'number for an option' => [['body' => 'x', 'color' => 1], ['color' => 'wrong_type']],
    'next line' => [['body' => "a\u{0085}b"], ['body' => 'invalid']],
    'reversed text' => [['body' => "a\u{202E}b"], ['body' => 'invalid']],
    'isolated text' => [['body' => "a\u{2066}b"], ['body' => 'invalid']],
    'soft hyphen' => [['body' => "a\u{00AD}b"], ['body' => 'invalid']],
    'Mongolian separator' => [['body' => "a\u{180E}b"], ['body' => 'invalid']],
    'Hangul filler' => [['body' => "a\u{3164}b"], ['body' => 'invalid']],
    'hidden tag text' => [['body' => "a\u{E0041}b"], ['body' => 'invalid']],
    'zero-width space' => [['body' => "a\u{200B}b"], ['body' => 'invalid']],
    'unknown field in broken UTF-8' => [['body' => 'x', "a\xff" => 1], ['a?' => 'unknown']],
    'several' => [['views' => 'x', 'z' => 1], ['body' => 'required', 'views' => 'wrong_type', 'z' => 'unknown']],
]);

it('reads typed JSON and the text of a form the same way', function (array $input): void {
    expect(InputReader::read(CreateNoteInput::class, $input))->toEqual(new CreateNoteInput("a\nb", 5, true, Color::Blue));
})->with([
    'JSON' => [['body' => "a\nb", 'views' => 5, 'urgent' => true, 'color' => 'blue']],
    'form' => [['body' => " a\r\nb ", 'views' => '5', 'urgent' => '1', 'color' => 'blue']],
    'objects' => [['body' => "a\nb", 'views' => 5, 'urgent' => true, 'color' => Color::Blue]],
]);

it('uses the defaults, accepts the maximum length and "0"', function (): void {
    expect(InputReader::read(CreateNoteInput::class, ['body' => str_repeat('é', 20), 'views' => '']))->toEqual(new CreateNoteInput(str_repeat('é', 20)))
        ->and(InputReader::read(CreateNoteInput::class, ['body' => str_repeat('😀', 10)])->body)->toBe(str_repeat('😀', 10))
        ->and(InputReader::read(CreateNoteInput::class, ['body' => '0', 'views' => '0', 'urgent' => '0'])->views)->toBe(0);
});

it('checks typed input from other code as well', function (): void {
    $this->grant(Permission::Propose);
    $create = fn (string $body) => app(Entrance::class)->enter(
        EntryPoint::Command,
        new Requester(RequesterKind::System, 'import'),
        $this->a->id,
        fn () => app(Runner::class)->run(CreateNote::class, new CreateNoteInput($body)),
    );

    expect($create('typed')->body)->toBe('typed')
        ->and($this->refusal(fn () => $create(str_repeat('a', 21)))->fields)->toBe(['body' => 'too_long']);
});

it('does not accept the input of another action', function (): void {
    $this->grant(Permission::Read);

    app(Trace::class)->set('user:1', null, null, EntryPoint::Screen);
    $this->in($this->a, fn () => app(Runner::class)->run(ReadNote::class, new RenameNoteInput(1, 'x')));
})->throws(LogicException::class, 'notes.read does not take');

it('reads input without fields', function (): void {
    expect(InputReader::read(NoInput::class, []))->toEqual(new NoInput)
        ->and($this->refusal(fn (): Input => InputReader::read(NoInput::class, ['x' => 1]))->fields)->toBe(['x' => 'unknown']);
});

it('accepts ordinary text in any script', function (string $text): void {
    expect(InputReader::read(CreateNoteInput::class, ['body' => $text])->body)->toBe($text);
})->with([
    'accents' => 'Łukasz Çelik-Noël', 'family' => '👨‍👩‍👧 feest', 'heart' => '❤️ 👍🏽', 'Persian' => 'می‌خواهم', 'Hindi' => 'क्‍ष नमस्ते',
    'Hebrew' => 'שלום', 'Arabic' => 'مرحبا', 'Chinese' => '李小龙', 'tab' => "a\tb",
]);

it('accepts a new line only where the field allows it', function (): void {
    expect($this->refusal(fn (): Input => InputReader::read(RenameNoteInput::class, ['id' => 1, 'body' => "a\nb"]))->fields)->toBe(['body' => 'invalid'])
        ->and(InputReader::reason("a\nb", true))->toBe("a\nb");
});

it('names a limited number of unknown fields, each shortened', function (): void {
    $names = array_map(fn (int $number): string => $number.str_repeat('é', 60), range(1, 5));
    $fields = $this->refusal(fn (): Input => InputReader::read(NoInput::class, array_fill_keys([...$names, ...range(1, 50)], 1)))->fields;

    expect($fields)->toHaveCount(10)
        ->and(array_key_first($fields))->toBe('1'.str_repeat('é', 49))
        ->and(json_encode($fields))->toBeString();
});
