<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreAdminUserRequest;
use App\Http\Requests\Admin\UpdateAdminUserRequest;
use App\Models\Role;
use App\Models\User;
use App\Services\AuditLogService;
use App\Support\DashboardCache;
use App\Support\QuerySearch;
use App\Support\RoleCache;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AdminUserController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = User::query()
            ->with(['role:id,name,description', 'faculty:id,slug,name,short_name'])
            ->withCount('applications')
            ->latest('id');

        if ($roleParam = $request->query('role')) {
            if ($roleParam !== 'ALL') {
                $query->whereHas('role', fn (Builder $q) => $q->where('name', $roleParam));
            }
        }

        if ($facultyParam = $request->query('faculty_id')) {
            if ($facultyParam !== 'ALL') {
                if (is_numeric($facultyParam)) {
                    $query->where('faculty_id', (int) $facultyParam);
                } else {
                    $query->whereHas('faculty', fn (Builder $fq) => $fq->where('slug', $facultyParam));
                }
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function (Builder $q) use ($search) {
                QuerySearch::whereLike($q, 'name', $search);
                QuerySearch::orWhereLike($q, 'email', $search);
                QuerySearch::orWhereLike($q, 'phone', $search);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 15), 1), 100);
        $paginator = $query->paginate($perPage);

        $includeSummary = filter_var($request->query('include_summary', '1'), FILTER_VALIDATE_BOOLEAN);
        $response = [
            'message' => 'Users retrieved successfully.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];

        if ($includeSummary) {
            $roleCounts = User::query()
                ->join('roles', 'users.role_id', '=', 'roles.id')
                ->selectRaw('roles.name as role_name, COUNT(users.id) as aggregate')
                ->groupBy('roles.name')
                ->pluck('aggregate', 'role_name');

            $response['summary'] = [
                'total' => (int) $roleCounts->sum(),
                'admin' => (int) ($roleCounts['admin'] ?? 0),
                'staff' => (int) ($roleCounts['staff'] ?? 0),
                'student' => (int) ($roleCounts['student'] ?? 0),
            ];
        }

        return response()->json($response);
    }

    public function store(StoreAdminUserRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $role = Role::firstOrCreate(
            ['name' => $validated['role']],
            ['description' => ucfirst($validated['role'])]
        );
        if ($role->wasRecentlyCreated) {
            RoleCache::forget();
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'role_id' => $role->id,
            'faculty_id' => $validated['role'] === 'staff' ? ($validated['faculty_id'] ?? null) : null,
            'phone' => $validated['phone'] ?? null,
        ]);

        $user->load(['role:id,name,description', 'faculty:id,slug,name,short_name'])
            ->loadCount('applications');

        app(AuditLogService::class)->record(
            $request->user(),
            'user.created',
            "Created {$role->name} user {$user->name} ({$user->email}).",
            'User',
            $user->id,
            ['role' => $role->name, 'faculty_id' => $user->faculty_id],
            $request
        );

        DashboardCache::bump();

        return response()->json([
            'message' => 'User created successfully.',
            'data' => $user,
        ], 201);
    }

    public function show(User $user): JsonResponse
    {
        $user->load(['role:id,name,description', 'faculty:id,slug,name,short_name'])
            ->loadCount('applications');

        return response()->json([
            'message' => 'User retrieved successfully.',
            'data' => $user,
        ]);
    }

    public function update(UpdateAdminUserRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();
        $actor = $request->user();

        if (isset($validated['role'])) {
            if ((int) $user->id === (int) $actor->id && $validated['role'] !== 'admin') {
                return response()->json([
                    'message' => 'You cannot remove your own administrator role.',
                ], 422);
            }

            $role = Role::firstOrCreate(
                ['name' => $validated['role']],
                ['description' => ucfirst($validated['role'])]
            );
            $user->role_id = $role->id;

            if ($validated['role'] !== 'staff') {
                $user->faculty_id = null;
            }
        }

        if (array_key_exists('name', $validated)) {
            $user->name = $validated['name'];
        }
        if (array_key_exists('email', $validated)) {
            $user->email = $validated['email'];
        }
        if (array_key_exists('phone', $validated)) {
            $user->phone = $validated['phone'];
        }
        if (array_key_exists('faculty_id', $validated)) {
            $user->faculty_id = $validated['faculty_id'];
        }
        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }

        $user->save();
        $user->refresh()->load(['role:id,name,description', 'faculty:id,slug,name,short_name'])
            ->loadCount('applications');

        app(AuditLogService::class)->record(
            $actor,
            'user.updated',
            "Updated user {$user->name} ({$user->email}).",
            'User',
            $user->id,
            ['role' => $user->role?->name, 'faculty_id' => $user->faculty_id],
            $request
        );

        DashboardCache::bump();

        return response()->json([
            'message' => 'User updated successfully.',
            'data' => $user,
        ]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        if ((int) $user->id === (int) $request->user()->id) {
            return response()->json([
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        $summary = "{$user->name} ({$user->email})";
        $deletedId = $user->id;
        $user->tokens()->delete();
        $user->delete();

        app(AuditLogService::class)->record(
            $request->user(),
            'user.deleted',
            "Deleted user {$summary}.",
            'User',
            $deletedId,
            [],
            $request
        );

        DashboardCache::bump();

        return response()->json([
            'message' => 'User deleted successfully.',
        ]);
    }
}
