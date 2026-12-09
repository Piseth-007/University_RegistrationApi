<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PortalNotification;
use App\Models\SupportTicket;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SupportTicketController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $request->user()->id)
            ->with(['application:id,reference_number', 'responder:id,name'])
            ->latest('id')
            ->get()
            ->map(fn (SupportTicket $t) => $this->formatTicket($t))
            ->values();

        return response()->json([
            'message' => 'Support tickets retrieved successfully.',
            'data' => $tickets,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'category' => ['required', 'string', 'max:100'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
            'application_id' => [
                'nullable',
                'integer',
                'exists:applications,id'
                ],
        ]);

        $user = $request->user();
        $applicationId = $validated['application_id'] ?? $user->applications()->latest('id')->value('id');

        $ticket = SupportTicket::create([
            'ticket_number' => SupportTicket::generateTicketNumber(),
            'user_id' => $user->id,
            'application_id' => $applicationId,
            'category' => $validated['category'],
            'subject' => $validated['subject'],
            'message' => $validated['message'],
            'status' => SupportTicket::STATUS_OPEN,
        ]);

        $ticket->load(['application:id,reference_number', 'responder:id,name']);

        return response()->json([
            'message' => 'Support request submitted successfully.',
            'data' => $this->formatTicket($ticket),
        ], 201);
    }

    public function show(Request $request, SupportTicket $ticket): JsonResponse
    {
        if ((int) $ticket->user_id !== (int) $request->user()->id) {
            return response()->json([
                'message' => 'You are not authorized to access this support ticket.',
            ], 403);
        }

        $ticket->load(['application:id,reference_number', 'responder:id,name']);

        return response()->json([
            'message' => 'Support ticket retrieved successfully.',
            'data' => $this->formatTicket($ticket),
        ]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $query = SupportTicket::query()
            ->with([
                'user:id,name,email',
                'application:id,reference_number',
                'responder:id,name'
                ])
            ->latest('id');

        if ($status = $request->query('status')) {
            if ($status !== 'ALL') {
                $query->where('status', $status);
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereRaw('LOWER(ticket_number) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(subject) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(message) LIKE ?', [$like])
                    ->orWhereHas('user', fn (Builder $uq) => $uq->whereRaw('LOWER(name) LIKE ?', [$like]));
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $items = collect($paginator->items())
            ->map(fn (SupportTicket $t) => $this->formatTicket($t))
            ->values();

        return response()->json([
            'message' => 'Support tickets retrieved successfully.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function adminReply(Request $request, SupportTicket $ticket): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(SupportTicket::STATUSES)],
            'staff_reply' => ['required', 'string', 'max:5000'],
        ]);

        $ticket->update([
            'status' => $validated['status'] ?? SupportTicket::STATUS_RESOLVED,
            'staff_reply' => $validated['staff_reply'],
            'replied_by' => $request->user()->id,
            'replied_at' => now(),
        ]);

        PortalNotification::create([
            'user_id' => $ticket->user_id,
            'application_id' => $ticket->application_id,
            'category' => PortalNotification::CATEGORY_ADMISSION,
            'title' => "Support reply on {$ticket->ticket_number}: {$ticket->subject}",
            'short_description' => mb_strimwidth($validated['staff_reply'], 0, 140, '...'),
            'full_message' => $validated['staff_reply'],
            'sender_office' => 'Student Support Desk — Office of Admissions',
            'action_label' => 'View Help & Support',
            'action_route' => '/help-support',
        ]);

        $ticket->refresh()->load(['user:id,name,email', 'application:id,reference_number', 'responder:id,name']);

        return response()->json([
            'message' => 'Support ticket updated successfully.',
            'data' => $this->formatTicket($ticket),
        ]);
    }

    private function formatTicket(SupportTicket $ticket): array
    {
        $payload = $ticket->toArray();
        $payload['status_label'] = $ticket->statusLabel();

        return $payload;
    }
}
