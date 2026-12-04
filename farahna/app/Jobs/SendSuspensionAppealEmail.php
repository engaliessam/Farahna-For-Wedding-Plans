<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class SendSuspensionAppealEmail implements ShouldBeEncrypted, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 600];

    public function __construct(
        private readonly string $email,
        private readonly string $appealToken,
    ) {}

    public function handle(): void
    {
        $mailer = (string) config('mail.default');
        if (in_array($mailer, ['log', 'array'], true)) {
            if (app()->environment(['local', 'testing'])) {
                Log::notice('Suspension appeal email simulated; the token was not logged.', $this->safeContext());

                return;
            }

            throw new RuntimeException('A deliverable mail transport is not configured.');
        }

        Mail::raw(
            "Your Farahna account was suspended. Appeal token: {$this->appealToken}. It expires in 7 days.",
            fn ($message) => $message->to($this->email)->subject('Farahna suspension appeal'),
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Suspension appeal email delivery failed.', $this->safeContext() + [
            'error_type' => $exception ? $exception::class : null,
        ]);
    }

    /** @return array<string, string> */
    private function safeContext(): array
    {
        return [
            'recipient_hash' => hash('sha256', mb_strtolower($this->email)),
            'token_hash' => hash('sha256', $this->appealToken),
        ];
    }
}
