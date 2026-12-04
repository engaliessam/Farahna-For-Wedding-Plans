<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ConversationResource;
use App\Http\Resources\MessageResource;
use App\Models\Booking;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\ActivityNotifier;
use App\Services\ConversationManager;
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
                'activeParticipants:id,name,avatar_url,role',
                'latestMessage',
                'latestMessage.sender:id,name,avatar_url',
            ])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->cursorPaginate(20);

        $conversationIds = $conversations->getCollection()->pluck('id');
        $unreadCounts = $conversationIds->isEmpty()
            ? collect()
            : Message::query()
                ->join('conversation_participants', function ($join) use ($userId) {
                    $join->on('conversation_participants.conversation_id', '=', 'messages.conversation_id')
                        ->where('conversation_participants.user_id', $userId)
                        ->whereNull('conversation_participants.left_at');
                })
                ->whereIn('messages.conversation_id', $conversationIds)
                ->where('messages.sender_id', '!=', $userId)
                ->whereColumn('messages.sequence', '>', 'conversation_participants.last_read_sequence')
                ->groupBy('messages.conversation_id')
                ->selectRaw('messages.conversation_id, COUNT(*) as aggregate')
                ->pluck('aggregate', 'messages.conversation_id');

        $conversations->setCollection($conversations->getCollection()->map(function (Conversation $conversation) use ($request, $unreadCounts) {
            $conversation->setAttribute('unread_count', (int) ($unreadCounts[$conversation->id] ?? 0));

            return (new ConversationResource($conversation))->resolve($request);
        }));

        return $conversations;
    }

    public function open(Request $request, Booking $booking, ConversationManager $conversations)
    {
        $vendorUserId = $booking->vendor->user_id;
        abort_unless($vendorUserId && in_array($request->user()->id, [$booking->user_id, $vendorUserId], true), 404);

        $conversation = $conversations->ensureForBooking($booking);
        $conversation->load('activeParticipants:id,name,avatar_url,role');

        return response()->json(['data' => (new ConversationResource($conversation))->resolve($request)], 201);
    }

    public function messages(Request $request, Conversation $conversation)
    {
        $this->participant($request, $conversation);

        $messages = $conversation->messages()->with('sender:id,name,avatar_url')->orderByDesc('sequence')->cursorPaginate(50);
        $messages->setCollection($messages->getCollection()->map(
            fn (Message $message) => (new MessageResource($message))->resolve($request)
        ));

        return $messages;
    }

    public function send(Request $request, Conversation $conversation, ActivityNotifier $notifications)
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['client_id' => ['required', 'uuid'], 'body' => ['required', 'string', 'max:4000']]);

        $message = DB::transaction(function () use ($conversation, $request, $data, $notifications) {
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $activeParticipant = DB::table('conversation_participants')
                ->where('conversation_id', $locked->id)
                ->where('user_id', $request->user()->id)
                ->whereNull('left_at')
                ->lockForUpdate()
                ->first();
            abort_unless($activeParticipant, 404);

            $existing = Message::where('conversation_id', $locked->id)
                ->where('sender_id', $request->user()->id)
                ->where('client_id', $data['client_id'])
                ->first();
            if ($existing) {
                return $existing;
            }
            $sequence = $locked->last_sequence + 1;
            $message = Message::create([...$data, 'conversation_id' => $locked->id, 'sender_id' => $request->user()->id, 'sequence' => $sequence]);
            $locked->update(['last_sequence' => $sequence, 'last_message_at' => now()]);

            $locked->activeParticipants()
                ->where('users.id', '!=', $request->user()->id)
                ->each(function ($recipient) use ($notifications, $request, $locked, $message) {
                    $notifications->user(
                        $recipient,
                        'message_received',
                        'New message',
                        $request->user()->name.' sent you a message.',
                        ($recipient->role === 'customer' ? '/account' : '/dashboard').'?section=messages&conversation='.$locked->id,
                        'message',
                        $message->id,
                        [],
                        'transactional',
                        'message-created:'.$message->id.':recipient:'.$recipient->id,
                    );
                });

            return $message;
        }, 3);

        return response()->json(['data' => (new MessageResource($message->load('sender:id,name,avatar_url')))->resolve($request)], 201);
    }

    public function read(Request $request, Conversation $conversation)
    {
        $this->participant($request, $conversation);
        $data = $request->validate(['sequence' => ['required', 'integer', 'min:0', 'max:'.$conversation->last_sequence]]);
        $sequence = (int) $data['sequence'];
        DB::table('conversation_participants')
            ->where('conversation_id', $conversation->id)
            ->where('user_id', $request->user()->id)
            ->whereNull('left_at')
            ->update([
                'last_read_sequence' => DB::raw("CASE WHEN last_read_sequence < {$sequence} THEN {$sequence} ELSE last_read_sequence END"),
                'updated_at' => now(),
            ]);

        return response()->noContent();
    }

    private function participant(Request $request, Conversation $conversation): void
    {
        abort_unless($conversation->participants()->where('users.id', $request->user()->id)->whereNull('conversation_participants.left_at')->exists(), 404);
    }
}
