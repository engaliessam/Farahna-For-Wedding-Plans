<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
        $query = SupportTicket::query()
            ->when(! $staff, fn ($q) => $q->where('requester_id', $request->user()->id))
            ->when($filters['status'] ?? null, fn ($q, $value) => $q->where('status', $value))
            ->when($filters['priority'] ?? null, fn ($q, $value) => $q->where('priority', $value))
            ->when($filters['category'] ?? null, fn ($q, $value) => $q->where('category', $value))
            ->when($filters['q'] ?? null, fn ($q, $value) => $q->where(fn ($search) => $search->where('reference', $value)->orWhere('subject', 'like', '%'.addcslashes($value, '%_').'%')))
            ->with(['requester:id,name,role', 'assignee:id,name', 'booking:id,reference', 'latestComment.author:id,name'])
            ->withCount('comments')
            ->latest('updated_at');

        return $query->paginate($filters['per_page'] ?? 20);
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
        $ticket = DB::transaction(function () use ($request, $data) {
            $ticket = SupportTicket::create([
                'reference' => 'SUP-'.now()->format('ymd').'-'.strtoupper(Str::random(6)),
                'requester_id' => $request->user()->id,
                'booking_id' => $data['booking_id'] ?? null,
                'category' => $data['category'],
                'subject' => $data['subject'],
                'status' => 'pending_staff',
            ]);
            SupportComment::create(['support_ticket_id' => $ticket->id, 'author_id' => $request->user()->id, 'body' => $data['body']]);

            return $ticket;
        }, 3);
        $notifications->admins('support_ticket_created', 'New support ticket', "{$ticket->reference}: {$ticket->subject}", '/admin?section=support&ticket='.$ticket->id, 'support_ticket', $ticket->id);

        return response()->json(['data' => $ticket->load(['requester:id,name,role', 'booking:id,reference'])], 201);
    }

    public function show(Request $request, SupportTicket $supportTicket)
    {
        $this->visible($request, $supportTicket);
        $comments = $supportTicket->comments()
            ->when(! $request->user()->hasCapability('support.manage'), fn ($q) => $q->where('internal', false))
            ->with('author:id,name,role')
            ->oldest()
            ->get();

        return response()->json(['data' => $supportTicket->load(['requester:id,name,role', 'assignee:id,name', 'booking:id,reference']), 'comments' => $comments]);
    }

    public function comment(Request $request, SupportTicket $supportTicket, ActivityNotifier $notifications)
    {
        $this->visible($request, $supportTicket);
        abort_if(in_array($supportTicket->status, ['closed'], true), 409, 'Closed tickets cannot receive replies.');
        $data = $request->validate(['body' => ['required', 'string', 'max:10000'], 'internal' => ['sometimes', 'boolean']]);
        $staff = $request->user()->hasCapability('support.manage');
        if (($data['internal'] ?? false) && ! $staff) {
            abort(403);
        }
        $comment = DB::transaction(function () use ($supportTicket, $request, $data, $staff) {
            $comment = SupportComment::create([...$data, 'support_ticket_id' => $supportTicket->id, 'author_id' => $request->user()->id]);
            if (! ($data['internal'] ?? false)) {
                $supportTicket->update(['status' => $staff ? 'pending_customer' : 'pending_staff', 'resolved_at' => null]);
            }

            return $comment;
        }, 3);
        if (! ($data['internal'] ?? false)) {
            if ($staff) {
                $notifications->user($supportTicket->requester, 'support_reply', 'Support replied', "Farahna replied to {$supportTicket->reference}.", '/'.($supportTicket->requester->role === 'vendor' ? 'dashboard' : 'account').'?section=support&ticket='.$supportTicket->id, 'support_ticket', $supportTicket->id);
            } else {
                $notifications->admins('support_reply', 'Customer replied to support', "{$supportTicket->reference} needs a response.", '/admin?section=support&ticket='.$supportTicket->id, 'support_ticket', $supportTicket->id);
            }
        }

        return response()->json(['data' => $comment->load('author:id,name,role')], 201);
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
        $data['resolved_at'] = ($data['status'] ?? null) === 'resolved' ? now() : (($data['status'] ?? null) ? null : $supportTicket->resolved_at);
        $supportTicket->update($data);
        if (isset($data['status'])) {
            $notifications->user($supportTicket->requester, 'support_status_changed', 'Support ticket updated', "{$supportTicket->reference} is now ".str_replace('_', ' ', $data['status']).'.', '/'.($supportTicket->requester->role === 'vendor' ? 'dashboard' : 'account').'?section=support&ticket='.$supportTicket->id, 'support_ticket', $supportTicket->id);
        }

        return response()->json(['data' => $supportTicket->fresh()->load(['requester:id,name,role', 'assignee:id,name'])]);
    }

    private function visible(Request $request, SupportTicket $ticket): void
    {
        abort_unless($ticket->requester_id === $request->user()->id || $request->user()->hasCapability('support.manage'), 404);
    }
}
