<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Compilers\BladeCompiler;
use PhpToken;
use Symfony\Component\Finder\Finder;

/** Finds forbidden code by its tokens. Unlike arch(), this also covers files without a class, such as routes. */
final readonly class SourceCode
{
    /**
     * @param  string  $name  matches class, function and method names, and class names in strings
     * @param  string  $text  matches other strings
     * @param  string  $code  matches the code up to and including the current token, without spaces and quotes
     */
    public function __construct(private string $name, private string $text, private string $code) {}

    /** @return list<string> */
    public function violations(string $code): array
    {
        $found = [];
        $before = '';

        $tokens = array_values(array_filter(PhpToken::tokenize($code), fn (PhpToken $token): bool => ! $token->isIgnorable()));

        foreach ($tokens as $index => $token) {
            $isText = $token->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE]);
            $value = $isText ? str_replace('\\\\', '\\', trim($token->text, '\'"')) : $token->text;
            $isName = $isText ? str_contains($value, '\\') : $token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE]);

            if (($isName && preg_match($this->name, $value) === 1)
                || ($isText && preg_match($this->text, $value) === 1)
                || preg_match($this->code, $before.$value) === 1) {
                // With the method or alias, so a list of exceptions can name exactly what is allowed.
                $next = $tokens[$index + 1] ?? null;
                $suffix = match (true) {
                    $next?->is(T_DOUBLE_COLON) => '::'.$tokens[$index + 2]->text,
                    $next?->is(T_AS) => ' as '.$tokens[$index + 2]->text,
                    default => '',
                };
                $found[] = "{$token->line} {$token->text}{$suffix}";
            }

            $before = substr($before.$value, -40);
        }

        return $found;
    }

    /**
     * @return list<string>
     */
    public function violationsInView(string $view): array
    {
        $blade = new BladeCompiler(new Filesystem, sys_get_temp_dir());
        $blade->withoutComponentTags();

        // Without an application, component tags stay as they are, so the PHP in their attributes is added.
        preg_match_all('/\s:[\w.:-]+=(?:"([^"]*)"|\'([^\']*)\')/', $view, $matches);
        $attributes = array_map(fn (string $php): string => "<?php {$php}; ?>", array_filter([...$matches[1], ...$matches[2]]));

        return $this->violations($blade->compileString($view).implode('', $attributes));
    }

    /**
     * @param  list<string>  $directories
     * @return array<string, list<string>> violations by path from the root
     */
    public function in(array $directories): array
    {
        $root = dirname(__DIR__, 2);
        $found = [];

        foreach (Finder::create()->files()->name('*.php')->in($directories)->exclude('vendor')->notPath('~(^|/)database/migrations/~')->sortByName() as $file) {
            $violations = str_ends_with($file->getFilename(), '.blade.php')
                ? $this->violationsInView($file->getContents())
                : $this->violations($file->getContents());

            if ($violations !== []) {
                $found[str_replace($root.'/', '', $file->getPathname())] = $violations;
            }
        }

        return $found;
    }
}
