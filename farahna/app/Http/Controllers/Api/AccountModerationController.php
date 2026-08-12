<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AccountSuspension;
use App\Models\SuspensionAppeal;
use App\Models\User;
use App\Services\IdentityNormalizer;
use App\Services\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountModerationController extends Controller
{
    public function suspend(Request $request, User $user, Notifier $notifier)
    {
        abort_if($user->role === 'admin', 409, 'Administrators cannot be suspended through this endpoint.');
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        $token = Str::random(48);
        $suspension = DB::transaction(function () use ($request, $user, $data, $token) {
            User::query()->lockForUpdate()->findOrFail($user->id);
            abort_if(AccountSuspension::where('user_id', $user->id)->where('status', 'active')->exists(), 409, 'Account is already suspended.');
            $record = AccountSuspension::create([
                'user_id' => $user->id, 'suspended_by' => $request->user()->id, 'reason' => $data['reason'],
                'appeal_token_hash' => hash('sha256', $token),
            ]);
            $user->update(['status' => 'suspended', 'auth_version' => $user->auth_version + 1]);
            $user->tokens()->delete();

            return $record;
        }, 3);
        $notifier->whatsapp($user->phone, "Your Farahna account was suspended. Appeal token: {$token}");

        return response()->json(['data' => $suspension, 'appeal_token' => app()->isLocal() ? $token : null]);
    }

    public function appeal(Request $request, IdentityNormalizer $normalizer)
    {
        $request->merge(['email' => $normalizer->email($request->input('email'))]);
        $data = $request->validate(['email' => ['required', 'email'], 'token' => ['required', 'string', 'size:48'], 'body' => ['required', 'string', 'max:5000']]);
        $user = User::where('email', $data['email'])->first();
        abort_unless($user, 404);
        $suspension = AccountSuspension::where('user_id', $user->id)->where('status', 'active')
            ->where('appeal_token_hash', hash('sha256', $data['token']))->first();
        abort_unless($suspension, 404);
        $appeal = SuspensionAppeal::firstOrCreate(['account_suspension_id' => $suspension->id], ['body' => $data['body']]);

        return response()->json(['data' => $appeal], 201);
    }

    public function decide(Request $request, SuspensionAppeal $suspensionAppeal)
    {
        $data = $request->validate(['decision' => ['required', 'in:approved,rejected'], 'reason' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($request, $suspensionAppeal, $data) {
            $appeal = SuspensionAppeal::query()->lockForUpdate()->findOrFail($suspensionAppeal->id);
            abort_unless($appeal->status === 'pending', 409, 'Appeal was already decided.');
            $appeal->update(['status' => $data['decision'], 'decision_reason' => $data['reason'], 'decided_by' => $request->user()->id, 'decided_at' => now()]);
            if ($data['decision'] === 'approved') {
                $suspension = AccountSuspension::query()->lockForUpdate()->findOrFail($appeal->account_suspension_id);
                $suspension->update(['status' => 'lifted', 'lifted_at' => now(), 'lifted_by' => $request->user()->id]);
                $suspension->user()->update(['status' => 'active', 'auth_version' => DB::raw('auth_version + 1')]);
            }
        }, 3);

        return response()->json(['data' => $suspensionAppeal->fresh('suspension')]);
    }
}
