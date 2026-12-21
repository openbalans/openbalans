<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\Jobs\BeanstalkdJob;
use Illuminate\Queue\Jobs\RedisJob;
use Illuminate\Queue\Jobs\SqsJob;
use Illuminate\Queue\RedisQueue;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Openbalans\Core\Contracts\Actions\OutcomeUnknown;
use Tests\Support\Actions\FailingJob;

use function Pest\Laravel\artisan;

pest()->use(RefreshDatabase::class);

beforeEach(fn (): int => FailingJob::$runs = 0);

$payload = fn (bool $isUnknown): string => json_encode([
    'uuid' => 'job-1', 'displayName' => FailingJob::class, 'job' => 'Illuminate\Queue\CallQueuedHandler@call', 'maxTries' => 3, 'attempts' => 0,
    'data' => ['commandName' => FailingJob::class, 'command' => serialize(new FailingJob($isUnknown))],
], JSON_THROW_ON_ERROR);

it('does not run a job again when the outcome is unknown, on the database queue (QUE-1, QUE-3)', function (bool $isUnknown, int $runs): void {
    dispatch(new FailingJob($isUnknown))->onConnection('database');
    artisan('queue:work', ['connection' => 'database', '--stop-when-empty' => true, '--sleep' => 0, '--memory' => 1024]);

    expect(FailingJob::$runs)->toBe($runs)->and(DB::table('jobs')->count())->toBe(0)->and(DB::table('failed_jobs')->count())->toBe(1);
})->with(['unknown' => [true, 1], 'another error' => [false, 3]]);

it('passes an unknown outcome on from the sync queue', function (): void {
    expect(fn () => dispatch(new FailingJob(true))->onConnection('sync')->beforeCommit())->toThrow(OutcomeUnknown::class)
        ->and(FailingJob::$runs)->toBe(1);
});

// Without the servers themselves: the real worker and job class, with a client that records what they ask.
it('removes a job with an unknown outcome instead of releasing it (QUE-1)', function (Closure $make, string $remove, string $release) use ($payload): void {
    foreach ([true, false] as $isUnknown) {
        [$job, $client] = $make($payload($isUnknown));
        assert($job instanceof Job);

        expect(fn () => app('queue.worker')->process('outside', $job, new WorkerOptions))->toThrow(RuntimeException::class)
            ->and($job->hasFailed())->toBe($isUnknown);
        $client->shouldHaveReceived($isUnknown ? $remove : $release)->once();
        $client->shouldNotHaveReceived($isUnknown ? $release : $remove);
    }
})->with([
    'redis' => [function (string $payload): array {
        $client = Mockery::spy(RedisQueue::class);

        return [new RedisJob(app(), $client, $payload, $payload, 'outside', 'default'), $client];
    }, 'deleteReserved', 'deleteAndRelease'],
    'sqs' => [function (string $payload): array {
        $client = Mockery::spy('Aws\Sqs\SqsClient');
        $message = ['MessageId' => '1', 'ReceiptHandle' => 'x', 'Body' => $payload, 'Attributes' => ['ApproximateReceiveCount' => 1]];

        return [new SqsJob(app(), $client, $message, 'outside', 'default'), $client];
    }, 'deleteMessage', 'changeMessageVisibility'],
]);

it('removes a job with an unknown outcome from beanstalkd (QUE-1)', function () use ($payload): void {
    $id = Mockery::mock('Pheanstalk\Contract\JobIdInterface', fn (MockInterface $mock) => $mock->allows(['getData' => $payload(true), 'getId' => '1']));
    $client = Mockery::spy('Pheanstalk\Pheanstalk');
    $client->allows('statsJob')->andReturn((object) ['reserves' => 1]);
    $job = new BeanstalkdJob(app(), $client, $id, 'outside', 'default');

    expect(fn () => app('queue.worker')->process('outside', $job, new WorkerOptions))->toThrow(OutcomeUnknown::class)->and($job->hasFailed())->toBeTrue();
    $client->shouldHaveReceived('delete')->once();
    $client->shouldNotHaveReceived('release');
});
