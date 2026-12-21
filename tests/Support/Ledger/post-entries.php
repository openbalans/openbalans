<?php

declare(strict_types=1);

// Posts entries in a process of its own: post-entries.php <start file> <administration> <user> <entry>:<seen>...
// Prints "ready", waits until the file exists so that all processes start together, and then prints one line per entry.

use Illuminate\Contracts\Console\Kernel;
use Openbalans\Contracts\Actions\Refused;
use Openbalans\Contracts\Actions\Runner;
use Openbalans\Ledger\Actions\Entries\PostEntry;
use Openbalans\Platform\Actions\Entrance;
use Openbalans\Platform\Actions\EntryPoint;
use Openbalans\Platform\Actions\Requester;
use Openbalans\Platform\Actions\RequesterKind;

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
