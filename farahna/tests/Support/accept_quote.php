<?php

declare(strict_types=1);

use App\Models\QuoteVersion;
use App\Models\User;
use App\Services\QuoteWorkflow;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[$script, $quoteVersionId, $customerId, $barrier] = $argv;

$deadline = microtime(true) + 15;
while (! file_exists($barrier)) {
    if (microtime(true) >= $deadline) {
        fwrite(STDERR, 'Timed out waiting for the concurrency barrier.');
        exit(3);
    }

    usleep(10_000);
}

try {
    DB::purge();
    $booking = app(QuoteWorkflow::class)->accept(
        QuoteVersion::findOrFail((int) $quoteVersionId),
        User::findOrFail((int) $customerId),
    );

    fwrite(STDOUT, json_encode(['booking_id' => $booking->id], JSON_THROW_ON_ERROR));
    exit(0);
} catch (ValidationException $exception) {
    fwrite(STDERR, json_encode($exception->errors(), JSON_THROW_ON_ERROR));
    exit(2);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception::class.': '.$exception->getMessage());
    exit(2);
}
