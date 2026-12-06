<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Faculty\StoreFacultyRequest;
use App\Http\Requests\Faculty\UpdateFacultyRequest;
use App\Models\Faculty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class FacultyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = Faculty::query()
            ->withCount([
                'majors' => fn ($q) => $q->where('is_active', true),
            ])
            ->orderBy('id');

        if (! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'ilike', "%{$search}%")
                    ->orWhere('short_name', 'ilike', "%{$search}%")
                    ->orWhere('description', 'ilike', "%{$search}%");
            });
        }

        $faculties = $query->get();

        return response()->json([
            'message' => 'Faculties retrieved successfully.',
            'data' => $faculties,
        ]);
    }

    public function show(Faculty $faculty): JsonResponse
    {
        $faculty->load([
            'majors' => fn ($q) => $q->where('is_active', true)->orderBy('id'),
        ])->loadCount([
            'majors' => fn ($q) => $q->where('is_active', true),
        ]);

        return response()->json([
            'message' => 'Faculty retrieved successfully.',
            'data' => $faculty,
        ]);
    }

    public function store(StoreFacultyRequest $request): JsonResponse
    {
        $validated = $request->validated();

        if (empty($validated['slug'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $faculty = Faculty::create($validated);

        return response()->json([
            'message' => 'Faculty created successfully.',
            'data' => $faculty,
        ], 201);
    }

    public function update(UpdateFacultyRequest $request, Faculty $faculty): JsonResponse
    {
        $faculty->update($request->validated());

        return response()->json([
            'message' => 'Faculty updated successfully.',
            'data' => $faculty->fresh(),
        ]);
    }

    public function destroy(Faculty $faculty): JsonResponse
    {
        $faculty->delete();

        return response()->json([
            'message' => 'Faculty deleted successfully.',
        ]);
    }
}
