<?php

declare(strict_types=1);

// Posts entries in a process of its own: post-entries.php <start file> <administration> <user> <entry>:<seen>...
// Prints "ready", waits until the file exists so that all processes start together, and then prints one line per entry.

use Illuminate\Contracts\Console\Kernel;
use Openbalans\Core\Actions\Entrance;
use Openbalans\Core\Actions\EntryPoint;
use Openbalans\Core\Actions\Requester;
use Openbalans\Core\Actions\RequesterKind;
use Openbalans\Core\Contracts\Actions\Refused;
use Openbalans\Core\Contracts\Actions\Runner;
use Openbalans\Core\Ledger\Actions\Entries\PostEntry;

require __DIR__.'/../../../vendor/autoload.php';

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
[, $start, $administration, $user] = $argv;
echo "ready\n";

while (! file_exists($start)) {
    usleep(1_000);
    clearstatcache();
}

foreach (array_slice($argv, 4) as $posting) {
    [$entry, $seen] = explode(':', $posting);

    try {
        $output = $app->make(Entrance::class)->enter(
            EntryPoint::Screen, new Requester(RequesterKind::User, $user), (int) $administration,
            fn () => $app->make(Runner::class)->run(PostEntry::class, ['entry' => $entry, 'seen' => $seen]),
        );
        echo "{$output->number}\n";
    } catch (Refused $refused) {
        echo "{$refused->refusal}\n";
    }
}
