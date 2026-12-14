<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Notification\StoreAnnouncementRequest;
use App\Jobs\BroadcastAnnouncementJob;
use App\Models\PortalNotification;
use App\Models\User;
use App\Support\QuerySearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $baseQuery = PortalNotification::query()
            ->where('user_id', $user->id);

        $query = (clone $baseQuery)
            ->with('application:id,reference_number,status')
            ->latest('id');

        if ($category = $request->query('category')) {
            if ($category !== 'ALL' && $category !== 'All') {
                $normalized = $this->normalizeCategory($category);
                $query->where('category', $normalized);
            }
        }

        if ($request->has('unread')) {
            $unreadParam = $request->query('unread');
            if ($unreadParam === 'true' || $unreadParam === '1' || $unreadParam === true) {
                $query->whereNull('read_at');
            } elseif ($unreadParam === 'false' || $unreadParam === '0' || $unreadParam === false) {
                $query->whereNotNull('read_at');
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function (Builder $q) use ($search) {
                QuerySearch::whereLike($q, 'title', $search);
                QuerySearch::orWhereLike($q, 'short_description', $search);
                QuerySearch::orWhereLike($q, 'full_message', $search);
                QuerySearch::orWhereLike($q, 'sender_office', $search);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $includeSummary = filter_var($request->query('include_summary', '1'), FILTER_VALIDATE_BOOLEAN);
        $summary = null;

        if ($includeSummary) {
            $categoryCounts = (clone $baseQuery)
                ->selectRaw('category, COUNT(*) as aggregate')
                ->groupBy('category')
                ->pluck('aggregate', 'category');

            $unreadCount = (clone $baseQuery)->whereNull('read_at')->count();

            $summary = [
                'total' => (int) $categoryCounts->sum(),
                'unread_count' => $unreadCount,
                'by_category' => [
                    'admission' => (int) ($categoryCounts[PortalNotification::CATEGORY_ADMISSION] ?? 0),
                    'documents' => (int) ($categoryCounts[PortalNotification::CATEGORY_DOCUMENTS] ?? 0),
                    'examination' => (int) ($categoryCounts[PortalNotification::CATEGORY_EXAMINATION] ?? 0),
                    'results' => (int) ($categoryCounts[PortalNotification::CATEGORY_RESULTS] ?? 0),
                    'announcement' => (int) ($categoryCounts[PortalNotification::CATEGORY_ANNOUNCEMENT] ?? 0),
                ],
            ];
        }

        $items = collect($paginator->items())
            ->map(fn (PortalNotification $notification) => $this->formatNotification($notification))
            ->values();

        $response = [
            'message' => 'Notifications retrieved successfully.',
            'data' => $items,
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];

        if ($summary !== null) {
            $response['summary'] = $summary;
        }

        return response()->json($response);
    }

    public function show(Request $request, PortalNotification $notification): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $notification)) {
            return $denied;
        }

        $notification->load('application:id,reference_number,status');

        return response()->json([
            'message' => 'Notification retrieved successfully.',
            'data' => $this->formatNotification($notification),
        ]);
    }

    public function markRead(Request $request, PortalNotification $notification): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $notification)) {
            return $denied;
        }

        if ($notification->read_at === null) {
            $notification->update(['read_at' => now()]);
        }

        $notification->load('application:id,reference_number,status');

        return response()->json([
            'message' => 'Notification marked as read.',
            'data' => $this->formatNotification($notification),
        ]);
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $updated = PortalNotification::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json([
            'message' => 'All notifications marked as read.',
            'data' => [
                'updated_count' => $updated,
            ],
        ]);
    }

    public function destroy(Request $request, PortalNotification $notification): JsonResponse
    {
        if ($denied = $this->ensureOwner($request, $notification)) {
            return $denied;
        }

        $notification->delete();

        return response()->json([
            'message' => 'Notification deleted successfully.',
        ]);
    }

    public function broadcastAnnouncement(StoreAnnouncementRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $officer = $request->user()->loadMissing('role');

        $targetQuery = User::query()
            ->whereHas('role', fn (Builder $q) => $q->where('name', 'student'));

        $explicitUserIds = null;
        $facultyId = null;

        if (! empty($validated['user_ids'])) {
            $explicitUserIds = array_values(array_unique(array_map('intval', $validated['user_ids'])));
            $targetQuery->whereIn('id', $explicitUserIds);
        } else {
            $facultyId = isset($validated['faculty_id']) ? (int) $validated['faculty_id'] : null;

            if ($officer->role?->name === 'staff' && $officer->faculty_id !== null) {
                $facultyId = (int) $officer->faculty_id;
            }

            if ($facultyId !== null) {
                $targetQuery->whereHas('applications', fn (Builder $q) => $q->where('faculty_id', $facultyId));
            }
        }

        $recipientsCount = $targetQuery->count();

        $category = $validated['category'] ?? PortalNotification::CATEGORY_ANNOUNCEMENT;
        $senderOffice = $validated['sender_office'] ?? 'Office of the University Registrar';

        if ($recipientsCount > 0) {
            BroadcastAnnouncementJob::dispatch(
                userIds: $explicitUserIds,
                facultyId: $facultyId,
                payload: [
                    'category' => $category,
                    'title' => $validated['title'],
                    'short_description' => $validated['short_description'],
                    'full_message' => $validated['full_message'],
                    'sender_office' => $senderOffice,
                    'action_label' => $validated['action_label'] ?? null,
                    'action_route' => $validated['action_route'] ?? null,
                ],
            );
        }

        return response()->json([
            'message' => 'Announcement broadcast successfully.',
            'data' => [
                'recipients_count' => $recipientsCount,
                'category' => $category,
                'title' => $validated['title'],
            ],
        ], 201);
    }

    private function ensureOwner(Request $request, PortalNotification $notification): ?JsonResponse
    {
        if ((int) $notification->user_id !== (int) $request->user()->id) {
            return response()->json([
                'message' => 'You are not authorized to access this notification.',
            ], 403);
        }

        return null;
    }

    private function normalizeCategory(string $category): string
    {
        return match (strtolower(trim($category))) {
            'admission' => PortalNotification::CATEGORY_ADMISSION,
            'documents', 'document' => PortalNotification::CATEGORY_DOCUMENTS,
            'examination', 'exam' => PortalNotification::CATEGORY_EXAMINATION,
            'results', 'result' => PortalNotification::CATEGORY_RESULTS,
            'announcement', 'announcements', 'university announcements' => PortalNotification::CATEGORY_ANNOUNCEMENT,
            default => strtolower(trim($category)),
        };
    }

    private function formatNotification(PortalNotification $notification): array
    {
        return [
            'id' => $notification->id,
            'category' => $notification->category,
            'category_label' => $notification->categoryLabel(),
            'title' => $notification->title,
            'short_description' => $notification->short_description,
            'full_message' => $notification->full_message,
            'sender_office' => $notification->sender_office,
            'related_application_id' => $notification->application_id,
            'related_application_reference' => $notification->application?->reference_number,
            'action_label' => $notification->action_label,
            'action_route' => $notification->action_route,
            'unread' => ! $notification->isRead(),
            'read_at' => $notification->read_at?->toIso8601String(),
            'created_at' => $notification->created_at?->toIso8601String(),
        ];
    }
}
