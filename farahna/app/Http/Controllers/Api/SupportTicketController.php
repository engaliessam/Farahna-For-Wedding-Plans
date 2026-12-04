<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SupportCommentResource;
use App\Http\Resources\SupportTicketResource;
use App\Models\Booking;
use App\Models\SupportComment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\ActivityNotifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportTicketController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['sometimes', 'in:open,pending_customer,pending_staff,resolved,closed'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'category' => ['sometimes', 'in:account,vendor,booking,payment,safety,other'],
            'q' => ['sometimes', 'string', 'max:100'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:50'],
        ]);
        $staff = $request->user()->hasCapability('support.manage');
        $latestComment = $staff ? 'latestComment' : 'latestPublicComment';
        $query = SupportTicket::query()
            ->when(! $staff, fn ($q) => $q->where('requester_id', $request->user()->id))
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->where('status', $value))
            ->when($filters['priority'] ?? null, fn ($q, $value) => $q->where('priority', $value))
            ->when($filters['category'] ?? null, fn ($q, $value) => $q->where('category', $value))
            ->when($filters['q'] ?? null, fn ($q, $value) => $q->where(fn ($search) => $search->where('reference', $value)->orWhere('subject', 'like', '%'.addcslashes($value, '%_').'%')))
            ->with(['requester:id,name,role', 'assignee:id,name', 'booking:id,reference', $latestComment.'.author:id,name,role'])
            ->when(
                $staff,
                fn ($q) => $q->withCount('comments'),
                fn ($q) => $q->withCount(['comments as comments_count' => fn ($comments) => $comments->where('internal', false)]),
            )
            ->latest('updated_at');

        $tickets = $query->paginate($filters['per_page'] ?? 20);
        $tickets->setCollection($tickets->getCollection()->map(
            fn (SupportTicket $ticket) => (new SupportTicketResource($ticket))->resolve($request)
        ));

        return $tickets;
    }

    public function store(Request $request, ActivityNotifier $notifications)
    {
        $data = $request->validate([
            'booking_id' => ['nullable', 'integer', 'exists:bookings,id'],
            'category' => ['required', 'in:account,vendor,booking,payment,safety,other'],
            'subject' => ['required', 'string', 'max:180'],
            'body' => ['required', 'string', 'max:10000'],
        ]);
        if (! empty($data['booking_id'])) {
            $booking = Booking::with('vendor:id,user_id')->findOrFail($data['booking_id']);
            abort_unless($request->user()->hasCapability('support.manage') || $booking->user_id === $request->user()->id || $booking->vendor?->user_id === $request->user()->id, 404);
        }
        $ticket = DB::transaction(function () use ($request, $data, $notifications) {
            $ticket = SupportTicket::create([
                'reference' => 'SUP-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'requester_id' => $request->user()->id,
                'booking_id' => $data['booking_id'] ?? null,
                'category' => $data['category'],
                'subject' => $data['subject'],
                'status' => 'pending_staff',
            ]);
            SupportComment::create(['support_ticket_id' => $ticket->id, 'author_id' => $request->user()->id, 'body' => $data['body']]);
            $notifications->capability(
                'support.manage',
                'support_ticket_created',
                'New support ticket',
                "{$ticket->reference}: {$ticket->subject}",
                '/admin?section=support&ticket='.$ticket->id,
                'support_ticket',
                $ticket->id,
                dedupeKey: 'support-ticket-created:'.$ticket->id,
            );

            return $ticket;
        }, 3);

        return response()->json(['data' => (new SupportTicketResource($ticket->load(['requester:id,name,role', 'booking:id,reference'])))->resolve($request)], 201);
    }

    public function show(Request $request, SupportTicket $supportTicket)
    {
        $this->visible($request, $supportTicket);
        $comments = $supportTicket->comments()
            ->when(! $request->user()->hasCapability('support.manage'), fn ($q) => $q->where('internal', false))
            ->with('author:id,name,role')
            ->orderBy('id')
            ->cursorPaginate(50);
        $comments->setCollection($comments->getCollection()->map(
            fn (SupportComment $comment) => (new SupportCommentResource($comment))->resolve($request)
        ));
        $supportTicket->load(['requester:id,name,role', 'assignee:id,name', 'booking:id,reference']);
        $request->user()->hasCapability('support.manage')
            ? $supportTicket->loadCount('comments')
            : $supportTicket->loadCount(['comments as comments_count' => fn ($query) => $query->where('internal', false)]);

        return response()->json([
            'data' => (new SupportTicketResource($supportTicket))->resolve($request),
            'comments' => $comments->items(),
            'comments_next_cursor' => $comments->nextCursor()?->encode(),
        ]);
    }

    public function comment(Request $request, SupportTicket $supportTicket, ActivityNotifier $notifications)
    {
        $this->visible($request, $supportTicket);
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'internal' => ['sometimes', 'boolean']]);
        $staff = $request->user()->hasCapability('support.manage');
        if (($data['internal'] ?? false) && ! $staff) {
            abort(403);
        }
        $comment = DB::transaction(function () use ($supportTicket, $request, $data, $staff, $notifications) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($supportTicket->id);
            abort_if($ticket->status === 'closed', 409, 'Closed tickets cannot receive replies.');

            $comment = SupportComment::create([...$data, 'support_ticket_id' => $ticket->id, 'author_id' => $request->user()->id]);
            if (! ($data['internal'] ?? false)) {
                $ticket->update(['status' => $staff ? 'pending_customer' : 'pending_staff', 'resolved_at' => null]);
                if ($staff) {
                    $notifications->user(
                        $ticket->requester,
                        'support_reply',
                        'Support replied',
                        "Farahna replied to {$ticket->reference}.",
                        '/'.($ticket->requester->role === 'vendor' ? 'dashboard' : 'account').'?section=support&ticket='.$ticket->id,
                        'support_ticket',
                        $ticket->id,
                        dedupeKey: 'support-comment:'.$comment->id.':requester:'.$ticket->requester_id,
                    );
                } else {
                    $notifications->capability(
                        'support.manage',
                        'support_reply',
                        'Customer replied to support',
                        "{$ticket->reference} needs a response.",
                        '/admin?section=support&ticket='.$ticket->id,
                        'support_ticket',
                        $ticket->id,
                        dedupeKey: 'support-comment:'.$comment->id.':staff',
                    );
                }
            }

            return $comment;
        }, 3);

        return response()->json(['data' => (new SupportCommentResource($comment->load('author:id,name,role')))->resolve($request)], 201);
    }

    public function update(Request $request, SupportTicket $supportTicket, ActivityNotifier $notifications)
    {
        abort_unless($request->user()->hasCapability('support.manage'), 403);
        $data = $request->validate([
            'status' => ['sometimes', 'in:open,pending_customer,pending_staff,resolved,closed'],
            'priority' => ['sometimes', 'in:low,normal,high,urgent'],
            'assignee_id' => ['sometimes', 'nullable', 'exists:users,id'],
        ]);
        if (! empty($data['assignee_id'])) {
            $assignee = User::findOrFail($data['assignee_id']);
            if (! $assignee->hasCapability('support.manage')) {
                throw ValidationException::withMessages(['assignee_id' => ['The assignee must have support management permission.']]);
            }
        }
        $supportTicket = DB::transaction(function () use ($supportTicket, $data, $notifications) {
            $ticket = SupportTicket::query()->lockForUpdate()->findOrFail($supportTicket->id);
            $data['resolved_at'] = ($data['status'] ?? null) === 'resolved' ? now() : (($data['status'] ?? null) ? null : $ticket->resolved_at);
            $ticket->update($data);
            if (isset($data['status'])) {
                $notifications->user(
                    $ticket->requester,
                    'support_status_changed',
                    'Support ticket updated',
                    "{$ticket->reference} is now ".str_replace('_', ' ', $data['status']).'.',
                    '/'.($ticket->requester->role === 'vendor' ? 'dashboard' : 'account').'?section=support&ticket='.$ticket->id,
                    'support_ticket',
                    $ticket->id,
                    dedupeKey: 'support-status:'.$ticket->id.':'.$data['status'].':'.$ticket->updated_at?->getTimestamp(),
                );
            }

            return $ticket;
        }, 3);

        return response()->json(['data' => (new SupportTicketResource($supportTicket->fresh()->load(['requester:id,name,role', 'assignee:id,name'])))->resolve($request)]);
    }

    private function visible(Request $request, SupportTicket $ticket): void
    {
        abort_unless($ticket->requester_id === $request->user()->id || $request->user()->hasCapability('support.manage'), 404);
    }
}
