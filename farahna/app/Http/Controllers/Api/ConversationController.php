<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ActivityNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ConversationController extends Controller
{
    public function index(Request $request)
    {
        $userId = $request->user()->id;
        $conversations = Conversation::query()
            ->whereHas('participants', fn ($q) => $q->where('users.id', $userId)->whereNull('conversation_participants.left_at'))
            ->with([
                'booking:id,reference,status,event_date',
                'participants:id,name,avatar_url,role',
                'latestMessage',
                'latestMessage.sender:id,name',
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->cursorPaginate(20);

        return $conversations->through(function (Conversation $conversation) use ($userId) {
            $participant = $conversation->participants->firstWhere('id', $userId);
            $conversation->setAttribute('unread_count', max(0, $conversation->last_sequence - (int) $participant?->pivot?->last_read_sequence));
            $conversation->setAttribute('other_participant', $conversation->participants->first(fn ($user) => $user->id !== $userId));

            return $conversation;
        });
    }

    public function open(Request $request, Booking $booking)
    {
        $vendorUserId = $booking->vendor->user_id;
        abort_unless($vendorUserId && in_array($request->user()->id, [$booking->user_id, $vendorUserId], true), 404);
        abort_unless(in_array($booking->status, ['confirmed', 'deposit_paid', 'completed'], true), 409, 'Chat opens after a booking is confirmed.');

        $conversation = DB::transaction(function () use ($booking, $vendorUserId) {
            Booking::query()->lockForUpdate()->findOrFail($booking->id);
            $conversation = Conversation::firstOrCreate(['booking_id' => $booking->id]);
            $conversation->participants()->syncWithoutDetaching([$booking->user_id, $vendorUserId]);

            return $conversation;
        }, 3);

        return response()->json(['data' => $conversation->load('participants:id,name,avatar_url')], 201);
    }

    public function messages(Request $request, Conversation $conversation)
    {
        $this->participant($request, $conversation);

        return $conversation->messages()->with('sender:id,name,avatar_url')->orderByDesc('sequence')->cursorPaginate(50);
    }

    public function send(Request $request, Conversation $conversation, ActivityNotifier $notifications)
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['client_id' => ['required', 'uuid'], 'body' => ['required', 'string', 'max:4000']]);

        $created = false;
        $message = DB::transaction(function () use ($conversation, $request, $data, &$created) {
            $existing = Message::where('conversation_id', $conversation->id)->where('client_id', $data['client_id'])->first();
            if ($existing) {
                return $existing;
            }
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $sequence = $locked->last_sequence + 1;
            $message = Message::create([...$data, 'conversation_id' => $locked->id, 'sender_id' => $request->user()->id, 'sequence' => $sequence]);
            $created = true;
            $locked->update(['last_sequence' => $sequence, 'last_message_at' => now()]);

            return $message;
        }, 3);
        if ($created) {
            $conversation->participants()->where('users.id', '!=', $request->user()->id)->each(function ($recipient) use ($notifications, $request, $conversation, $message) {
                $notifications->user(
                    $recipient,
                    'message_received',
                    'New message',
                    $request->user()->name.' sent you a message.',
                    ($recipient->role === 'customer' ? '/account' : '/dashboard').'?section=messages&conversation='.$conversation->id,
                    'message',
                    $message->id,
                );
            });
        }

        return response()->json(['data' => $message->load('sender:id,name,avatar_url')], 201);
    }

    public function read(Request $request, Conversation $conversation)
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['sequence' => ['required', 'integer', 'min:0', 'max:'.$conversation->last_sequence]]);
        $participant = DB::table('conversation_participants')->where('conversation_id', $conversation->id)
            ->where('user_id', $request->user()->id);
        $current = (int) $participant->value('last_read_sequence');
        $participant->update(['last_read_sequence' => max($current, (int) $data['sequence']), 'updated_at' => now()]);

        return response()->noContent();
    }

    private function participant(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->participants()->where('users.id', $request->user()->id)->whereNull('conversation_participants.left_at')->exists(), 404);
    }
}
