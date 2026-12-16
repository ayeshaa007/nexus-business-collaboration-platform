<?php

use App\Models\Deal;
use App\Models\User;
use App\Services\EscrowService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $dealPublicId, $actorPublicId, $barrierDir, $index] = $argv;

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
    $actor = User::query()->where('public_id', $actorPublicId)->firstOrFail();
    $deal = Deal::query()->where('public_id', $dealPublicId)->firstOrFail();

    $escrow = $app->make(EscrowService::class)->create($actor, $deal, []);

    fwrite(STDOUT, json_encode(['ok' => true, 'escrowId' => $escrow->public_id]));
} catch (ValidationException $exception) {
    fwrite(STDOUT, json_encode([
        'ok' => false,
        'kind' => 'validation',
        'errors' => $exception->errors(),
        'message' => $exception->getMessage(),
    ]));
} catch (Throwable $exception) {
    fwrite(STDOUT, json_encode([
        'ok' => false,
        'kind' => 'exception',
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ]));
}
