<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

pest()->use(RefreshDatabase::class);

it('creates the infrastructure tables', function (string $table): void {
    expect(Schema::hasTable($table))->toBeTrue();
})->with(['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs']);

it('writes to and reads from the database', function (): void {
    Cache::store('database')->put('greeting', 'hallo', 60);

    expect(Cache::store('database')->get('greeting'))->toBe('hallo');
});
