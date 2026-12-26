<?php

declare(strict_types=1);

namespace Tests\Support;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/** A migrated SQLite file per process, copied for each test: migrating takes seconds, mostly in fsync, and a copy does not. */
final class TemplateDatabase
{
    /** @var array<string, string> the template for each way of migrating */
    private static array $templates = [];

    /**
     * Points the connection at a new copy, and gives its file. The caller deletes it.
     *
     * @param  Closure(): mixed  $migrate  migrates the connection; it runs once per process for each kind
     */
    public static function copy(string $connection, string $kind, Closure $migrate): string
    {
        $template = self::$templates[$kind] ??= self::make($connection, $migrate);
        $file = self::newFile();
        copy($template, $file);
        self::use($connection, $file);

        return $file;
    }

    public static function delete(string $connection, string $file): void
    {
        DB::purge($connection);
        File::delete([$file, "{$file}-journal", "{$file}-wal", "{$file}-shm"]);
    }

    /** @param  Closure(): mixed  $migrate */
    private static function make(string $connection, Closure $migrate): string
    {
        $file = self::newFile();
        register_shutdown_function(fn () => File::delete($file));
        self::use($connection, $file);
        $migrate();
        DB::purge($connection);

        return $file;
    }

    private static function newFile(): string
    {
        $file = sys_get_temp_dir().'/openbalans-'.Str::uuid().'.sqlite';
        touch($file);

        return $file;
    }

    /** Without waiting for the disk: a test database never has to survive a crash. Other connections still see each commit. */
    private static function use(string $connection, string $file): void
    {
        config([
            "database.connections.{$connection}.url" => null, "database.connections.{$connection}.database" => $file,
            "database.connections.{$connection}.synchronous" => 'off',
        ]);
        DB::purge($connection);
    }
}
