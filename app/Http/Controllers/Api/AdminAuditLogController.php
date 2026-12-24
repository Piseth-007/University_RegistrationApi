<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\QuerySearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminAuditLogController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = AuditLog::query()
            ->with('actor:id,name,email')
            ->latest('id');

        if ($action = $request->query('action')) {
            if ($action !== 'ALL') {
                $query->where('action', $action);
            }
        }

        if ($targetType = $request->query('target_type')) {
            if ($targetType !== 'ALL') {
                $query->where('target_type', $targetType);
            }
        }

        if ($actorId = $request->query('actor_id')) {
            $query->where('actor_id', (int) $actorId);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function (Builder $q) use ($search) {
                QuerySearch::whereLike($q, 'action', $search);
                QuerySearch::orWhereLike($q, 'description', $search);
                QuerySearch::orWhereLike($q, 'target_type', $search);
                QuerySearch::orWhereLike($q, 'ip_address', $search);
                $q->orWhereHas('actor', function (Builder $aq) use ($search) {
                    QuerySearch::whereLike($aq, 'name', $search);
                    QuerySearch::orWhereLike($aq, 'email', $search);
                });
            });
        }

        $perPage = min(max((int) $request->query('per_page', 20), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'message' => 'Audit logs retrieved successfully.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }
}
