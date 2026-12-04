<?php

namespace App\Services;

use App\Jobs\ProcessOutboxMessage;
use App\Models\OutboxMessage;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class OutboxRelay
{
    public function relay(?int $batchSize = null): int
    {
        $this->reconcileExpiredLeases();
        $claimed = $this->claim($batchSize ?? (int) config('communications.outbox.batch_size', 50));

        foreach ($claimed as $message) {
            try {
                ProcessOutboxMessage::dispatch($message->id, (string) $message->lease_token);
            } catch (Throwable $exception) {
                $this->releaseAfterDispatchFailure($message, $exception);
            }
        }

        return $claimed->count();
    }

    public function reconcileExpiredLeases(): int
    {
        $now = now();
        $failed = OutboxMessage::query()
            ->where('status', 'processing')
            ->where('leased_until', '<=', $now)
            ->whereColumn('attempts', '>=', 'max_attempts')
            ->update([
                'status' => 'failed',
                'failed_at' => $now,
                'lease_token' => null,
                'leased_until' => null,
                'last_error' => 'Delivery lease expired after the final attempt.',
                'updated_at' => $now,
            ]);
        $released = OutboxMessage::query()
            ->where('status', 'processing')
            ->where('leased_until', '<=', $now)
            ->whereColumn('attempts', '<', 'max_attempts')
            ->update([
                'status' => 'pending',
                'available_at' => $now,
                'lease_token' => null,
                'leased_until' => null,
                'last_error' => 'An expired delivery lease was recovered.',
                'updated_at' => $now,
            ]);
        $failed += OutboxMessage::query()
            ->where('status', 'pending')
            ->whereColumn('attempts', '>=', 'max_attempts')
            ->update([
                'status' => 'failed',
                'failed_at' => $now,
                'last_error' => 'The outbox attempt limit was reached.',
                'updated_at' => $now,
            ]);

        return $failed + $released;
    }

    /** @return Collection<int, OutboxMessage> */
    private function claim(int $batchSize): Collection
    {
        return DB::transaction(function () use ($batchSize): Collection {
            $messages = OutboxMessage::query()
                ->where('status', 'pending')
                ->where('available_at', '<=', now())
                ->whereColumn('attempts', '<', 'max_attempts')
                ->orderBy('id')
                ->limit(max(1, min($batchSize, 500)))
                ->lockForUpdate()
                ->get();

            foreach ($messages as $message) {
                $leaseToken = (string) Str::uuid();
                $message->update([
                    'status' => 'processing',
                    'attempts' => $message->attempts + 1,
                    'lease_token' => $leaseToken,
                    'leased_until' => now()->addSeconds(max(10, (int) config('communications.outbox.lease_seconds', 120))),
                    'last_error' => null,
                ]);
            }

            return $messages;
        }, 3);
    }

    private function releaseAfterDispatchFailure(OutboxMessage $message, Throwable $exception): void
    {
        OutboxMessage::query()
            ->whereKey($message->id)
            ->where('status', 'processing')
            ->where('lease_token', $message->lease_token)
            ->update([
                'status' => 'pending',
                'available_at' => now()->addSeconds(10),
                'lease_token' => null,
                'leased_until' => null,
                'last_error' => mb_substr('Queue handoff failed: '.$exception::class, 0, 500),
                'updated_at' => now(),
            ]);
    }
}
