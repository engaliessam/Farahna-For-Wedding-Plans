<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\AccountSuspension;
use App\Models\SuspensionAppeal;
use App\Models\User;
use App\Models\Vendor;
use App\Notifications\MarketplaceActivity;
use Illuminate\Database\Seeder;
use Illuminate\Notifications\DatabaseNotification;

class ButtonAuditSeeder extends Seeder
{
    public function run(): void
    {
        Vendor::query()
            ->whereIn('slug', ['nile-garden-mansoura', 'delta-lens-mansoura'])
            ->update([
                'status' => 'active',
                'verification_status' => 'verified',
                'published_at' => now(),
            ]);

        Vendor::query()
            ->whereIn('slug', ['lamia-bridal-mansoura', 'outside-market-hall'])
            ->update([
                'status' => 'pending',
                'verification_status' => 'unverified',
                'user_id' => null,
                'claimed_at' => null,
                'published_at' => null,
            ]);

        Booking::query()
            ->where('reference', 'BKG-SEED-GROWTH')
            ->update([
                'event_date' => '2026-09-07',
                'status' => 'deposit_paid',
                'cancelled_at' => null,
                'cancellation_reason' => null,
            ]);

        $customer = User::query()->where('email', 'couple@farahna.test')->firstOrFail();

        foreach ([
            ['email' => 'makeup@farahna.test', 'token' => 'button-audit-lift', 'body' => 'Identity and ownership records are attached for a complete suspension review.'],
            ['email' => 'outside@farahna.test', 'token' => 'button-audit-reject', 'body' => 'Please review the account suspension and the unsupported service-area decision.'],
        ] as $fixture) {
            $user = User::query()->where('email', $fixture['email'])->firstOrFail();
            $user->update(['status' => 'suspended']);
            $suspension = AccountSuspension::query()->updateOrCreate(
                ['appeal_token_hash' => hash('sha256', $fixture['token'])],
                [
                    'user_id' => $user->id,
                    'suspended_by' => User::query()->where('email', 'admin@farahna.test')->value('id'),
                    'reason' => 'Deterministic browser audit suspension.',
                    'appeal_token_expires_at' => now()->addDay(),
                    'appeal_token_consumed_at' => now(),
                    'vendor_status_snapshot' => [],
                    'status' => 'active',
                    'lifted_at' => null,
                    'lifted_by' => null,
                ],
            );
            SuspensionAppeal::query()->updateOrCreate(
                ['account_suspension_id' => $suspension->id],
                [
                    'body' => $fixture['body'],
                    'status' => 'pending',
                    'decision_reason' => null,
                    'decided_by' => null,
                    'decided_at' => null,
                ],
            );
        }

        foreach (range(1, 12) as $number) {
            DatabaseNotification::query()->updateOrCreate(
                ['id' => sprintf('00000000-0000-4000-8000-%012d', $number)],
                [
                    'type' => MarketplaceActivity::class,
                    'notifiable_type' => User::class,
                    'notifiable_id' => $customer->id,
                    'data' => [
                        'kind' => 'button_audit',
                        'title' => "Button audit notification {$number}",
                        'body' => 'Deterministic notification pagination fixture.',
                        'action_url' => '/account?section=bookings',
                        'resource_type' => 'booking',
                        'resource_id' => $number,
                    ],
                    'read_at' => null,
                    'created_at' => now()->subMinutes(20 - $number),
                    'updated_at' => now()->subMinutes(20 - $number),
                ],
            );
        }

        $this->command?->info('Deterministic browser button-audit fixtures loaded.');
    }
}
