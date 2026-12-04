<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountSuspension;
use App\Models\SuspensionAppeal;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStatusLog;
use App\Services\ActivityNotifier;
use App\Services\AuditTrail;
use App\Services\IdentityNormalizer;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountModerationController extends Controller
{
    public function suspend(Request $request, User $user, Notifier $notifier, AuditTrail $audit)
    {
        abort_if($user->role === 'admin' || $user->id === $request->user()->id, 409, 'Administrators cannot suspend this account.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:10', 'max:2000']]);
        $token = Str::random(48);
        $suspension = DB::transaction(function () use ($request, $user, $data, $token, $audit, $notifier) {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if(AccountSuspension::where('user_id', $user->id)->where('status', 'active')->exists(), 409, 'Account is already suspended.');
            $vendors = Vendor::query()->where('user_id', $user->id)->lockForUpdate()->get();
            $snapshot = $vendors->mapWithKeys(fn ($vendor) => [(string) $vendor->id => $vendor->status])->all();
            $record = AccountSuspension::create([
                'user_id' => $user->id,
                'suspended_by' => $request->user()->id,
                'reason' => $data['reason'],
                'appeal_token_hash' => hash('sha256', $token),
                'appeal_token_expires_at' => now()->addDays(7),
                'vendor_status_snapshot' => $snapshot,
            ]);
            foreach ($vendors->where('status', 'active') as $vendor) {
                $vendor->update(['status' => 'suspended', 'is_featured' => false]);
                VendorStatusLog::create([
                    'vendor_id' => $vendor->id,
                    'changed_by' => $request->user()->id,
                    'from_status' => 'active',
                    'to_status' => 'suspended',
                    'reason' => "account_suspension:{$record->id}",
                ]);
            }
            $user->update(['status' => 'suspended', 'auth_version' => $user->auth_version + 1]);
            $user->tokens()->delete();
            $audit->record('account.suspended', $user, $request, [
                'reason' => $data['reason'],
                'suspension_id' => $record->id,
                'vendor_ids' => array_keys($snapshot),
            ]);

            $deliveryKey = 'account-suspension:'.$record->id;
            if ($user->phone) {
                $notifier->whatsapp(
                    $user->phone,
                    "Your Farahna account was suspended. Appeal token: {$token}. It expires in 7 days.",
                    $user,
                    'security',
                    $deliveryKey.':whatsapp',
                );
            }
            if ($user->email) {
                $notifier->email(
                    $user->email,
                    'Farahna suspension appeal',
                    "Your Farahna account was suspended. Appeal token: {$token}. It expires in 7 days.",
                    $user,
                    'security',
                    $deliveryKey.':email',
                );
            }

            return $record;
        }, 3);

        return response()->json(['data' => [
            'id' => $suspension->id,
            'user_id' => $suspension->user_id,
            'status' => $suspension->status,
            'reason' => $suspension->reason,
            'appeal_token_expires_at' => $suspension->appeal_token_expires_at,
            'created_at' => $suspension->created_at,
        ], 'appeal_token' => app()->environment(['local', 'testing']) ? $token : null]);
    }

    public function appeal(Request $request, IdentityNormalizer $normalizer)
    {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string', 'size:48'],
            'body' => ['required', 'string', 'min:20', 'max:5000'],
        ]);
        $user = User::where('email', $data['email'])->first();
        abort_unless($user, 404);
        $suspension = AccountSuspension::where('user_id', $user->id)
            ->where('status', 'active')
            ->where('appeal_token_hash', hash('sha256', $data['token']))
            ->where('appeal_token_expires_at', '>', now())
            ->whereNull('appeal_token_consumed_at')
            ->first();
        abort_unless($suspension, 404);
        $appeal = DB::transaction(function () use ($suspension, $data) {
            $suspension = AccountSuspension::query()->lockForUpdate()->findOrFail($suspension->id);
            abort_if($suspension->appeal_token_consumed_at, 409, 'This appeal token has already been used.');
            $appeal = SuspensionAppeal::firstOrCreate(
                ['account_suspension_id' => $suspension->id],
                ['body' => $data['body']]
            );
            if ($appeal->wasRecentlyCreated) {
                $suspension->update(['appeal_token_consumed_at' => now()]);
            }

            return $appeal;
        }, 3);

        return response()->json(['data' => $this->appealPayload($appeal)], $appeal->wasRecentlyCreated ? 201 : 200);
    }

    public function appeals(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:pending,approved,rejected'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $appeals = SuspensionAppeal::query()
            ->when($filters['status'] ?? 'pending', fn ($query, $status) => $query->where('status', $status))
            ->with('suspension.user:id,name,email,phone,role,status')
            ->latest()->paginate($filters['per_page'] ?? 30)->withQueryString();
        $appeals->through(fn ($appeal) => $this->appealPayload($appeal, true));

        return response()->json($appeals);
    }

    public function decide(Request $request, SuspensionAppeal $suspensionAppeal, AuditTrail $audit, ActivityNotifier $notifications)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);
        $appeal = DB::transaction(function () use ($request, $suspensionAppeal, $data, $audit) {
            $appeal = SuspensionAppeal::query()->lockForUpdate()->findOrFail($suspensionAppeal->id);
            abort_unless($appeal->status === 'pending', 409, 'Appeal was already decided.');
            $appeal->update([
                'status' => $data['decision'],
                'decision_reason' => $data['reason'],
                'decided_by' => $request->user()->id,
                'decided_at' => now(),
            ]);
            $suspension = AccountSuspension::query()->with('user')->lockForUpdate()->findOrFail($appeal->account_suspension_id);
            if ($data['decision'] === 'approved') {
                $suspension->update(['status' => 'lifted', 'lifted_at' => now(), 'lifted_by' => $request->user()->id]);
                $suspension->user()->update(['status' => 'active', 'auth_version' => DB::raw('auth_version + 1')]);
                foreach ($suspension->vendor_status_snapshot ?? [] as $vendorId => $originalStatus) {
                    if ($originalStatus !== 'active') {
                        continue;
                    }
                    $vendor = Vendor::query()->lockForUpdate()->find($vendorId);
                    $last = $vendor?->statusLogs()->latest('id')->first();
                    if ($vendor?->status === 'suspended' && $last?->reason === "account_suspension:{$suspension->id}") {
                        $vendor->update(['status' => 'active']);
                        VendorStatusLog::create([
                            'vendor_id' => $vendor->id,
                            'changed_by' => $request->user()->id,
                            'from_status' => 'suspended',
                            'to_status' => 'active',
                            'reason' => "appeal_approved:{$appeal->id}",
                        ]);
                    }
                }
            }
            $audit->record('account.appeal_decided', $appeal, $request, [
                'decision' => $data['decision'], 'reason' => $data['reason'],
                'suspension_id' => $suspension->id,
            ]);

            return $appeal->fresh('suspension.user');
        }, 3);
        try {
            $notifications->user(
                $appeal->suspension->user,
                'appeal_decided',
                $data['decision'] === 'approved' ? 'Account suspension lifted' : 'Suspension appeal decision',
                $data['reason'],
                '/account',
                'suspension_appeal',
                $appeal->id,
            );
        } catch (\Throwable $error) {
            report($error);
        }

        return response()->json(['data' => $this->appealPayload($appeal, true)]);
    }

    private function appealPayload(SuspensionAppeal $appeal, bool $includeAccount = false): array
    {
        return [
            'id' => $appeal->id,
            'status' => $appeal->status,
            'body' => $appeal->body,
            'decision_reason' => $appeal->decision_reason,
            'decided_at' => $appeal->decided_at,
            'created_at' => $appeal->created_at,
            'account' => $includeAccount && $appeal->relationLoaded('suspension') ? [
                'id' => $appeal->suspension->user?->id,
                'name' => $appeal->suspension->user?->name,
                'email' => $appeal->suspension->user?->email,
                'role' => $appeal->suspension->user?->role,
                'status' => $appeal->suspension->user?->status,
                'suspension_reason' => $appeal->suspension->reason,
            ] : null,
        ];
    }
}
