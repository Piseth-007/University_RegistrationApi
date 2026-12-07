<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Major\StoreMajorRequest;
use App\Http\Requests\Major\UpdateMajorRequest;
use App\Models\Major;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class MajorController extends Controller
{
    private const CACHE_KEY_ACTIVE = 'catalog:majors:active';

    public function index(Request $request): JsonResponse
    {
        $includeInactive = $request->boolean('include_inactive');
        $facultyParam = $request->query('faculty_id');
        $degreeLevel = $request->query('degree_level');
        $studyMode = $request->query('study_mode');
        $search = trim((string) $request->query('search', ''));

        $isDefaultQuery = ! $includeInactive
            && empty($facultyParam)
            && (empty($degreeLevel) || $degreeLevel === 'ALL')
            && (empty($studyMode) || $studyMode === 'ALL')
            && $search === '';

        if ($isDefaultQuery) {
            $majors = Cache::remember(self::CACHE_KEY_ACTIVE, 300, function () {
                return Major::query()
                    ->with('faculty')
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->get();
            });
        } else {
            $query = Major::query()
                ->with('faculty')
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
                $query->where('study_mode', $studyMode);
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'ilike', "%{$search}%")
                        ->orWhere('summary', 'ilike', "%{$search}%")
                        ->orWhereHas('faculty', fn ($fq) => $fq->where('name', 'ilike', "%{$search}%"));
                });
            }

            $majors = $query->get();
        }

        return response()->json([
            'message' => 'Majors retrieved successfully.',
            'data' => $majors,
        ]);
    }

    public function show(Major $major): JsonResponse
    {
        $major->load('faculty');

        return response()->json([
            'message' => 'Major retrieved successfully.',
            'data' => $major,
        ]);
    }

    public function store(StoreMajorRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $major = Major::create($validated)->load('faculty');
        Cache::forget(self::CACHE_KEY_ACTIVE);
        Cache::forget('catalog:faculties:active');

        return response()->json([
            'message' => 'Major created successfully.',
            'data' => $major,
        ], 201);
    }

    public function update(UpdateMajorRequest $request, Major $major): JsonResponse
    {
        $major->update($request->validated());
        Cache::forget(self::CACHE_KEY_ACTIVE);
        Cache::forget('catalog:faculties:active');

        return response()->json([
            'message' => 'Major updated successfully.',
            'data' => $major->fresh()->load('faculty'),
        ]);
    }

    public function destroy(Major $major): JsonResponse
    {
        $major->delete();
        Cache::forget(self::CACHE_KEY_ACTIVE);
        Cache::forget('catalog:faculties:active');

        return response()->json([
            'message' => 'Major deleted successfully.',
        ]);
    }
}
