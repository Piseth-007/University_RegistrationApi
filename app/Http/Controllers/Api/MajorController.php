<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Major\StoreMajorRequest;
use App\Http\Requests\Major\UpdateMajorRequest;
use App\Models\Major;
use App\Services\AuditLogService;
use App\Support\DashboardCache;
use App\Support\QuerySearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MajorController extends Controller
{
    private const CACHE_KEY_ACTIVE = 'catalog:majors:active';

    private const CATALOG_VERSION_KEY = 'catalog:majors:version';

    public static function catalogVersion(): int
    {
        return (int) Cache::rememberForever(self::CATALOG_VERSION_KEY, static fn (): int => 1);
    }

    public static function bumpCatalogVersion(): void
    {
        Cache::forget(self::CACHE_KEY_ACTIVE);
        if (Cache::has(self::CATALOG_VERSION_KEY)) {
            Cache::increment(self::CATALOG_VERSION_KEY);
        } else {
            Cache::forever(self::CATALOG_VERSION_KEY, 2);
        }
    }

    private const SUMMARY_COLUMNS = [
        'id',
        'faculty_id',
        'slug',
        'name',
        'degree_level',
        'study_modes',
        'is_active',
    ];

    private const FULL_COLUMNS = [
        'id',
        'faculty_id',
        'slug',
        'name',
        'degree_level',
        'study_modes',
        'admission_requirements',
        'is_active',
    ];

    public function index(Request $request): JsonResponse
    {
        $includeInactive = $request->boolean('include_inactive');
        $summaryOnly = $request->boolean('summary_only');
        $facultyParam = $request->query('faculty_id');
        $degreeLevel = $request->query('degree_level');
        $studyMode = $request->query('study_mode');
        $search = trim((string) $request->query('search', ''));
        $perPage = (int) $request->query('per_page', 0);

        $columns = $summaryOnly ? self::SUMMARY_COLUMNS : self::FULL_COLUMNS;

        $isCacheableQuery = ! $includeInactive
            && (empty($degreeLevel) || $degreeLevel === 'ALL')
            && (empty($studyMode) || $studyMode === 'ALL')
            && $search === ''
            && $perPage <= 0;

        if ($isCacheableQuery) {
            $facultyKey = empty($facultyParam) || $facultyParam === 'ALL' ? 'all' : (string) $facultyParam;
            $cacheKey = sprintf(
                'catalog:majors:v%d:s_%d:f_%s',
                self::catalogVersion(),
                $summaryOnly ? 1 : 0,
                $facultyKey,
            );

            $majors = Cache::remember($cacheKey, 300, function () use ($columns, $facultyParam) {
                $q = Major::query()
                    ->select($columns)
                    ->with('faculty:id,slug,name,short_name')
                    ->where('is_active', true)
                    ->orderBy('id');

                if ($facultyParam && $facultyParam !== 'ALL') {
                    if (is_numeric($facultyParam)) {
                        $q->where('faculty_id', (int) $facultyParam);
                    } else {
                        $q->whereHas('faculty', fn ($fq) => $fq->where('slug', $facultyParam));
                    }
                }

                return $q->get()->toArray();
            });

            return response()->json([
                'message' => 'Majors retrieved successfully.',
                'data' => $majors,
            ])->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
        }

        $query = Major::query()
            ->select($columns)
            ->with('faculty:id,slug,name,short_name')
            ->orderBy('id');

        if (! $includeInactive) {
            $query->where('is_active', true);
        }

        if ($facultyParam) {
            if (is_numeric($facultyParam)) {
                $query->where('faculty_id', (int) $facultyParam);
            } else {
                $query->whereHas('faculty', fn ($q) => $q->where('slug', $facultyParam));
            }
        }

        if ($degreeLevel && $degreeLevel !== 'ALL') {
            $query->where('degree_level', $degreeLevel);
        }

        if ($studyMode && $studyMode !== 'ALL') {
            $query->whereJsonContains('study_modes', $studyMode);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                QuerySearch::whereLike($q, 'name', $search);
                $q->orWhereHas('faculty', fn ($fq) => QuerySearch::whereLike($fq, 'name', $search));
            });
        }

        if ($perPage > 0) {
            $paginated = $query->paginate(min($perPage, 100));

            return response()->json([
                'message' => 'Majors retrieved successfully.',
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
            'message' => 'Majors retrieved successfully.',
            'data' => $query->get(),
        ]);
    }

    public function show(Major $major): JsonResponse
    {
        $cached = Cache::remember("catalog:major:{$major->id}", 300, function () use ($major) {
            return $major->load('faculty:id,slug,name,short_name')->toArray();
        });

        return response()->json([
            'message' => 'Major retrieved successfully.',
            'data' => $cached,
        ])->header('Cache-Control', 'public, max-age=60, stale-while-revalidate=300');
    }

    public function store(StoreMajorRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $validated['slug'] = $this->generateUniqueSlug($validated['name']);
        }

        $validated['study_modes'] = Major::normalizeStudyModes($validated['study_modes'] ?? null);

        $major = Major::create($validated)->load('faculty:id,slug,name,short_name');
        self::bumpCatalogVersion();
        Cache::forget('catalog:faculties:active');
        Cache::forget("catalog:faculty:{$major->faculty_id}");
        DashboardCache::bump();

        app(AuditLogService::class)->record(
            $request->user(),
            'major.created',
            "Created major {$major->name}.",
            'Major',
            $major->id,
            ['slug' => $major->slug, 'faculty_id' => $major->faculty_id],
            $request
        );

        return response()->json([
            'message' => 'Major created successfully.',
            'data' => $major,
        ], 201);
    }

    public function update(UpdateMajorRequest $request, Major $major): JsonResponse
    {
        $oldFacultyId = $major->faculty_id;
        $validated = $request->validated();

        if (array_key_exists('slug', $validated) && empty($validated['slug'])) {
            $validated['slug'] = $this->generateUniqueSlug($validated['name'] ?? $major->name, $major->id);
        }

        if (array_key_exists('study_modes', $validated)) {
            $validated['study_modes'] = Major::normalizeStudyModes($validated['study_modes']);
        }

        $major->update($validated);
        self::bumpCatalogVersion();
        Cache::forget("catalog:major:{$major->id}");
        Cache::forget('catalog:faculties:active');
        Cache::forget("catalog:faculty:{$oldFacultyId}");
        Cache::forget("catalog:faculty:{$major->faculty_id}");
        DashboardCache::bump();

        app(AuditLogService::class)->record(
            $request->user(),
            'major.updated',
            "Updated major {$major->name}.",
            'Major',
            $major->id,
            ['slug' => $major->slug, 'faculty_id' => $major->faculty_id],
            $request
        );

        return response()->json([
            'message' => 'Major updated successfully.',
            'data' => $major->fresh()->load('faculty:id,slug,name,short_name'),
        ]);
    }

    private function generateUniqueSlug(string $name, ?int $ignoreId = null): string
    {
        $base = Str::slug($name) ?: 'major';
        $slug = $base;
        $counter = 2;

        while (Major::query()
            ->where('slug', $slug)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$base}-{$counter}";
            $counter++;
        }

        return $slug;
    }

    public function destroy(Request $request, Major $major): JsonResponse
    {
        $majorId = $major->id;
        $majorName = $major->name;
        $majorSlug = $major->slug;
        $facultyId = $major->faculty_id;
        $major->delete();
        self::bumpCatalogVersion();
        Cache::forget("catalog:major:{$majorId}");
        Cache::forget('catalog:faculties:active');
        Cache::forget("catalog:faculty:{$facultyId}");
        DashboardCache::bump();

        app(AuditLogService::class)->record(
            $request->user(),
            'major.deleted',
            "Deleted major {$majorName}.",
            'Major',
            $majorId,
            ['slug' => $majorSlug, 'faculty_id' => $facultyId],
            $request
        );

        return response()->json([
            'message' => 'Major deleted successfully.',
        ]);
    }
}
