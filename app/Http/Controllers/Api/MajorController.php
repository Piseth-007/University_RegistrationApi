<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Major\StoreMajorRequest;
use App\Http\Requests\Major\UpdateMajorRequest;
use App\Models\Major;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class MajorController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Major::query()
            ->with('faculty')
            ->orderBy('id');

        if (! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        if ($facultyParam = $request->query('faculty_id')) {
            if (is_numeric($facultyParam)) {
                $query->where('faculty_id', (int) $facultyParam);
            } else {
                $query->whereHas('faculty', fn ($q) => $q->where('slug', $facultyParam));
            }
        }

        if ($degreeLevel = $request->query('degree_level')) {
            if ($degreeLevel !== 'ALL') {
                $query->where('degree_level', $degreeLevel);
            }
        }

        if ($studyMode = $request->query('study_mode')) {
            if ($studyMode !== 'ALL') {
                $query->where('study_mode', $studyMode);
            }
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('summary', 'ilike', "%{$search}%")
                    ->orWhereHas('faculty', fn ($fq) => $fq->where('name', 'ilike', "%{$search}%"));
            });
        }

        $majors = $query->get();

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

        return response()->json([
            'message' => 'Major created successfully.',
            'data' => $major,
        ], 201);
    }

    public function update(UpdateMajorRequest $request, Major $major): JsonResponse
    {
        $major->update($request->validated());

        return response()->json([
            'message' => 'Major updated successfully.',
            'data' => $major->fresh()->load('faculty'),
        ]);
    }

    public function destroy(Major $major): JsonResponse
    {
        $major->delete();

        return response()->json([
            'message' => 'Major deleted successfully.',
        ]);
    }
}
