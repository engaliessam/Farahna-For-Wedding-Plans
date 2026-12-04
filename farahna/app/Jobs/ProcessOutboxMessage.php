<?php

namespace App\Jobs;

use App\Models\OutboxMessage;
use App\Services\OutboxProcessor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class ProcessOutboxMessage implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(
        public readonly int $outboxMessageId,
        public readonly string $leaseToken,
    ) {}

    public function handle(OutboxProcessor $processor): void
    {
        $message = OutboxMessage::query()
            ->whereKey($this->outboxMessageId)
            ->where('status', 'processing')
            ->where('lease_token', $this->leaseToken)
            ->first();
        if (! $message) {
            return;
        }

        try {
            $outcome = $processor->process($message);
            $this->finish($outcome);
        } catch (Throwable $exception) {
            $this->retryOrFail($exception);
        }
    }

    private function finish(string $outcome): void
    {
        OutboxMessage::query()
            ->whereKey($this->outboxMessageId)
            ->where('status', 'processing')
            ->where('lease_token', $this->leaseToken)
            ->update([
                'status' => $outcome,
                'processed_at' => now(),
                'lease_token' => null,
                'leased_until' => null,
                'last_error' => null,
                'updated_at' => now(),
            ]);
    }

    private function retryOrFail(Throwable $exception): void
    {
        DB::transaction(function () use ($exception): void {
            $message = OutboxMessage::query()
                ->whereKey($this->outboxMessageId)
                ->where('status', 'processing')
                ->where('lease_token', $this->leaseToken)
                ->lockForUpdate()
                ->first();
            if (! $message) {
                return;
            }

            $terminal = $message->attempts >= $message->max_attempts;
            $delay = min(3600, 5 * (2 ** max(0, $message->attempts - 1)));
            $message->update([
                'status' => $terminal ? 'failed' : 'pending',
                'available_at' => $terminal ? $message->available_at : now()->addSeconds($delay),
                'failed_at' => $terminal ? now() : null,
                'lease_token' => null,
                'leased_until' => null,
                // Do not persist provider responses or payload content in errors.
                'last_error' => mb_substr($exception::class, 0, 500),
            ]);
        }, 3);

        Log::warning('Outbox delivery attempt failed.', [
            'outbox_message_id' => $this->outboxMessageId,
            'error_type' => $exception::class,
        ]);
    }
}
