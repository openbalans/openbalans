<?php

declare(strict_types=1);

use Symfony\Component\Finder\Finder;

$root = dirname(__DIR__, 2);
$files = fn (): Finder => Finder::create()->files()->in($root)->ignoreDotFiles(false)->ignoreVCSIgnored(true);

it('has no Markdown files outside docs', function () use ($files): void {
    $allowed = ['CLAUDE.md', 'README.md', 'SECURITY.md'];
    $found = [];

    foreach ($files()->name('*.md')->notPath('~^(docs|\.claude)/~') as $file) {
        $found[] = $file->getRelativePathname();
    }

    expect(array_values(array_diff($found, $allowed)))->toBe([]);
});

it('only has to-dos with an issue or task number', function () use ($files): void {
    $violations = [];

    foreach ($files()->name(['*.php', '*.js', '*.css', '*.yml', '*.neon'])->notName('RepositoryTest.php') as $file) {
        foreach (explode("\n", $file->getContents()) as $number => $line) {
            if (preg_match('/\b(TODO|FIXME)\b/', $line) === 1 && preg_match('/#\d+|\bM\d+-\d+/', $line) !== 1) {
                $violations[] = $file->getRelativePathname().':'.($number + 1);
            }
        }
    }

    expect($violations)->toBe([]);
});

it('explains every direct dependency in an ADR (SUP-3)', function () use ($root): void {
    $composer = json_decode((string) file_get_contents($root.'/composer.json'), true);
    $core = json_decode((string) file_get_contents($root.'/core/composer.json'), true);
    $npm = json_decode((string) file_get_contents($root.'/package.json'), true);
    $decisions = implode("\n", array_map(file_get_contents(...), (array) glob($root.'/docs/decisions/*.md')));

    $dependencies = array_keys([...$composer['require'], ...$core['require'], ...$composer['require-dev'], ...$npm['dependencies'], ...$npm['devDependencies']]);
    $missing = array_filter(
        $dependencies,
        fn (string $name): bool => $name !== 'php' && ! str_starts_with($name, 'openbalans/') && ! str_contains($decisions, "`{$name}`"),
    );

    expect(array_values($missing))->toBe([]);
});

it('uses no floating point in code that handles amounts (LED-3, LED-4)', function () use ($root): void {
    $functions = ['round', 'floor', 'ceil', 'fdiv', 'fmod', 'floatval', 'doubleval', 'number_format'];
    $violations = [];

    foreach (Finder::create()->files()->name('*.php')->in([$root.'/core/src/Ledger', $root.'/core/src/Contracts', $root.'/core/src/Ui', $root.'/core/data', $root.'/core/database'])->exclude('vendor') as $file) {
        $tokens = array_values(array_filter(PhpToken::tokenize($file->getContents()), fn (PhpToken $token): bool => ! $token->isIgnorable()));

        foreach ($tokens as $index => $token) {
            $isMethod = isset($tokens[$index - 1]) && $tokens[$index - 1]->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION]);
            $name = strtolower(ltrim($token->text, '\\'));

            // The division operator returns a float for uneven results; use intdiv() or exact decimals.
            $isViolation = $token->is([T_DNUMBER, T_DOUBLE_CAST, '/', T_DIV_EQUAL])
                || ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && in_array($name, ['float', 'double'], true))
                || ($token->is([T_STRING, T_NAME_FULLY_QUALIFIED]) && ! $isMethod && in_array($name, $functions, true));

            if ($isViolation) {
                $violations[] = "{$file->getRelativePathname()}:{$token->line} {$token->text}";
            }
        }
    }

    expect($violations)->toBe([]);
});

$printsToken = fn (string $view): bool => preg_match('/@csrf\b|\bcsrf_field\s*\(|\b_token\b/', $view) === 1;

it('keeps the CSRF token out of forms (SEC-6)', function () use ($root, $printsToken): void {
    $found = [];

    foreach (Finder::create()->files()->name('*.blade.php')->in([$root.'/core', $root.'/extensions'])->exclude('vendor') as $file) {
        if ($printsToken($file->getContents())) {
            $found[] = $file->getPathname();
        }
    }

    expect($found)->toBe([], 'An injected form around ours would take over the token. Give the form hx-nonce; htmx-security.js adds the token (ADR-0005).');
});

it('reports a CSRF token in a form (SEC-6)', function (string $view, bool $expected) use ($printsToken): void {
    expect($printsToken($view))->toBe($expected);
})->with([
    ['<form>@csrf</form>', true],
    ['<form>{{ csrf_field() }}</form>', true],
    ['<input type="hidden" name="_token">', true],
    ['<meta name="csrf-token" content="{{ csrf_token() }}">', false],
]);
