<?php

declare(strict_types=1);

use App\Models\User;
use App\Services\WalletService;
use Illuminate\Contracts\Console\Kernel;

$backendPath = dirname(__DIR__, 3);
require $backendPath.'/vendor/autoload.php';
$app = require $backendPath.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$actorId = (int) ($argv[1] ?? 0);
$senderWalletId = (int) ($argv[2] ?? 0);
$recipientWalletId = (int) ($argv[3] ?? 0);
$idempotencyKey = (string) ($argv[4] ?? '');
$barrierPath = (string) ($argv[5] ?? '');
$deadline = microtime(true) + 15;

while (! is_file($barrierPath) && microtime(true) < $deadline) {
    usleep(10000);
}

if (! is_file($barrierPath)) {
    fwrite(STDERR, "Concurrency barrier timed out.\n");
    exit(2);
}

try {
    $actor = User::query()->findOrFail($actorId);
    $transaction = app(WalletService::class)->postTransfer(
        $actor,
        [$senderWalletId => -80, $recipientWalletId => 80],
        $idempotencyKey,
        'mysql_concurrency_probe',
    );
    echo json_encode(['status' => 'posted', 'transaction_id' => $transaction->id], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode([
        'status' => str_contains($exception->getMessage(), 'Insufficient wallet balance') ? 'insufficient' : 'error',
        'class' => $exception::class,
        'message' => $exception->getMessage(),
    ], JSON_THROW_ON_ERROR);
}
