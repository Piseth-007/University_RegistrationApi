<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Faculty\StoreFacultyRequest;
use App\Http\Requests\Faculty\UpdateFacultyRequest;
use App\Models\Faculty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class FacultyController extends Controller
{
    private const CACHE_KEY_ACTIVE = 'catalog:faculties:active';

    private const LIST_COLUMNS = [
        'id',
        'slug',
        'name',
        'short_name',
        'description',
        'is_active',
    ];

    public function index(Request $request): JsonResponse
    {
        $includeInactive = $request->boolean('include_inactive');
        $search = trim((string) $request->query('search', ''));
        $perPage = (int) $request->query('per_page', 0);

        if (! $includeInactive && $search === '' && $perPage <= 0) {
            $faculties = Cache::remember(self::CACHE_KEY_ACTIVE, 300, function () {
                return Faculty::query()
                    ->select(self::LIST_COLUMNS)
                    ->where('is_active', true)
                    ->withCount([
                        'majors' => fn ($q) => $q->where('is_active', true),
                    ])
                    ->orderBy('id')
                    ->get()
                    ->toArray();
            });

            return response()->json([
                'message' => 'Faculties retrieved successfully.',
                'data' => $faculties,
            ]);
        }

        $query = Faculty::query()
            ->select(self::LIST_COLUMNS)
            ->withCount([
                'majors' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('id');

        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('short_name', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        if ($perPage > 0) {
            $paginated = $query->paginate(min($perPage, 100));

            return response()->json([
                'message' => 'Faculties retrieved successfully.',
                'data' => $paginated->items(),
                'meta' => [
                    'current_page' => $paginated->currentPage(),
                    'last_page' => $paginated->lastPage(),
                    'per_page' => $paginated->perPage(),
                    'total' => $paginated->total(),
                ],
            ]);
        }

        return response()->json([
            'message' => 'Faculties retrieved successfully.',
            'data' => $query->get(),
        ]);
    }

    public function show(Faculty $faculty): JsonResponse
    {
        $cached = Cache::remember("catalog:faculty:{$faculty->id}", 300, function () use ($faculty) {
            return $faculty->load([
                'majors' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
            ])->loadCount([
                'majors' => fn ($q) => $q->where('is_active', true),
            ])->toArray();
        });

        return response()->json([
            'message' => 'Faculty retrieved successfully.',
            'data' => $cached,
        ]);
    }

    public function store(StoreFacultyRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $validated['slug'] = $this->generateUniqueSlug($validated['name']);
        }

        $faculty = Faculty::create($validated);
        Cache::forget(self::CACHE_KEY_ACTIVE);

        return response()->json([
            'message' => 'Faculty created successfully.',
            'data' => $faculty,
        ], 201);
    }

    public function update(UpdateFacultyRequest $request, Faculty $faculty): JsonResponse
    {
        $validated = $request->validated();

        if (array_key_exists('slug', $validated) && empty($validated['slug'])) {
            $validated['slug'] = $this->generateUniqueSlug($validated['name'] ?? $faculty->name, $faculty->id);
        }

        $faculty->update($validated);
        Cache::forget(self::CACHE_KEY_ACTIVE);
        Cache::forget("catalog:faculty:{$faculty->id}");
        Cache::forget('catalog:majors:active');

        return response()->json([
            'message' => 'Faculty updated successfully.',
            'data' => $faculty->fresh(),
        ]);
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'faculty';
        $slug = $base;
        $counter = 2;

        while (Faculty::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function destroy(Faculty $faculty): JsonResponse
    {
        $facultyId = $faculty->id;
        $faculty->delete();
        Cache::forget(self::CACHE_KEY_ACTIVE);
        Cache::forget("catalog:faculty:{$facultyId}");
        Cache::forget('catalog:majors:active');

        return response()->json([
            'message' => 'Faculty deleted successfully.',
        ]);
    }
}
