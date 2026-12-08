<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ContactInquiry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ContactInquiryController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'subject' => ['required', 'string', 'max:255'],
            'message' => ['required', 'string', 'max:5000'],
        ]);

        $inquiry = ContactInquiry::create([
            ...$validated,
            'status' => ContactInquiry::STATUS_NEW,
        ]);

        return response()->json([
            'message' => 'Your inquiry has been submitted successfully. Our admissions team will respond shortly.',
            'data' => $inquiry,
        ], 201);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $query = ContactInquiry::query()
            ->with('responder:id,name')
            ->latest('id');

        if ($status = $request->query('status')) {
            if ($status !== 'ALL') {
                $query->where('status', $status);
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereRaw('LOWER(full_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(email) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(subject) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(message) LIKE ?', [$like]);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'message' => 'Contact inquiries retrieved successfully.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function adminUpdate(Request $request, ContactInquiry $inquiry): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(ContactInquiry::STATUSES)],
            'admin_reply' => ['nullable', 'string', 'max:5000'],
        ]);

        $hasReply = ! empty($validated['admin_reply']);

        $inquiry->update([
            'status' => $validated['status'] ?? ($hasReply ? ContactInquiry::STATUS_REPLIED : $inquiry->status),
            'admin_reply' => $validated['admin_reply'] ?? $inquiry->admin_reply,
            'replied_by' => $hasReply ? $request->user()->id : $inquiry->replied_by,
            'replied_at' => $hasReply ? now() : $inquiry->replied_at,
        ]);

        $inquiry->refresh()->load('responder:id,name');

        return response()->json([
            'message' => 'Contact inquiry updated successfully.',
            'data' => $inquiry,
        ]);
    }
}
