<?php

use App\Services\WalletService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $barrierDir, $index, $firstUserId, $secondUserId] = $argv;

touch($barrierDir.'/ready-'.$index);

$deadline = microtime(true) + 15.0;

while (! (file_exists($barrierDir.'/ready-1') && file_exists($barrierDir.'/ready-2'))) {
    if (microtime(true) > $deadline) {
        fwrite(STDOUT, json_encode(['ok' => false, 'kind' => 'barrier_timeout']));
        exit(2);
    }

    usleep(2_000);
}

try {
    $ids = $index === '1'
        ? [(int) $firstUserId, (int) $secondUserId]
        : [(int) $secondUserId, (int) $firstUserId];

    $lockedIds = DB::transaction(function () use ($app, $ids): array {
        $wallets = $app->make(WalletService::class)->lockWalletsForUsers($ids, 'USD');

        // Hold both locks long enough for the other worker to attempt its own
        // lock sequence while this transaction is still open.
        usleep(300_000);

        return array_keys($wallets);
    });

    fwrite(STDOUT, json_encode(['ok' => true, 'lockedIds' => $lockedIds]));
} catch (Throwable $exception) {
    fwrite(STDOUT, json_encode([
        'ok' => false,
        'kind' => 'exception',
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ]));
}
