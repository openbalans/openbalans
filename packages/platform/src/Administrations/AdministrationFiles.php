<?php

declare(strict_types=1);

namespace Openbalans\Platform\Administrations;

use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

/** The default disk, limited to the directory of the current administration (DATA-2). */
final class AdministrationFiles
{
    public function put(string $path, string $contents): void
    {
        if (! Storage::disk()->put($this->path($path), $contents)) {
            throw new RuntimeException('The file could not be written.');
        }
    }

    public function get(string $path): ?string
    {
        return Storage::disk()->get($this->path($path));
    }

    /** @return resource|null */
    public function readStream(string $path): mixed
    {
        return Storage::disk()->readStream($this->path($path));
    }

    public function exists(string $path): bool
    {
        return Storage::disk()->exists($this->path($path));
    }

    public function delete(string $path): void
    {
        Storage::disk()->delete($this->path($path));
    }

    private function path(string $path): string
    {
        // An allow list: no part starts with a dot, and nothing needs decoding. Keep original file names in the database.
        if (preg_match('~^[\w-][\w.-]*(/[\w-][\w.-]*)*$~D', $path) !== 1) {
            throw new InvalidArgumentException('The path may only contain letters, digits, dashes, dots and slashes.');
        }

        return 'administrations/'.app(CurrentAdministration::class)->id().'/'.$path;
    }
}
