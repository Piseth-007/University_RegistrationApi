<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\NewsArticle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NewsArticleController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = NewsArticle::query()
            ->where('is_published', true)
            ->latest('published_at')
            ->latest('id');

        if ($category = $request->query('category')) {
            if ($category !== 'ALL' && $category !== 'All News') {
                $query->where('category', $category);
            }
        }

        if ($request->boolean('featured')) {
            $query->where('is_featured', true);
        }

        if ($search = trim((string) $request->query('search', ''))) {
            $like = '%'.strtolower($search).'%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereRaw('LOWER(title) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(summary) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(content) LIKE ?', [$like]);
            });
        }

        $perPage = min(max((int) $request->query('per_page', 12), 1), 100);
        $paginator = $query->paginate($perPage);

        return response()->json([
            'message' => 'News articles retrieved successfully.',
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(NewsArticle $article): JsonResponse
    {
        if (! $article->is_published) {
            return response()->json([
                'message' => 'Article not found.',
            ], 404);
        }

        return response()->json([
            'message' => 'News article retrieved successfully.',
            'data' => $article,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'category' => ['sometimes', 'string', 'max:100'],
            'summary' => ['required', 'string', 'max:1000'],
            'content' => ['required', 'string'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'author_office' => ['nullable', 'string', 'max:255'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        $isPublished = $validated['is_published'] ?? true;

        $article = NewsArticle::create([
            ...$validated,
            'slug' => NewsArticle::generateUniqueSlug($validated['title']),
            'category' => $validated['category'] ?? 'Admissions',
            'author_office' => $validated['author_office'] ?? 'Office of Admissions & Academic Records',
            'is_featured' => $validated['is_featured'] ?? false,
            'is_published' => $isPublished,
            'published_at' => $isPublished ? now() : null,
            'created_by' => $request->user()->id,
        ]);

        return response()->json([
            'message' => 'News article created successfully.',
            'data' => $article,
        ], 201);
    }

    public function update(Request $request, NewsArticle $article): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'category' => ['sometimes', 'string', 'max:100'],
            'summary' => ['sometimes', 'required', 'string', 'max:1000'],
            'content' => ['sometimes', 'required', 'string'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'author_office' => ['nullable', 'string', 'max:255'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
        ]);

        if (isset($validated['title']) && $validated['title'] !== $article->title) {
            $validated['slug'] = NewsArticle::generateUniqueSlug($validated['title'], $article->id);
        }

        if (isset($validated['is_published']) && $validated['is_published'] && $article->published_at === null) {
            $validated['published_at'] = now();
        }

        $article->update($validated);

        return response()->json([
            'message' => 'News article updated successfully.',
            'data' => $article->refresh(),
        ]);
    }

    public function destroy(NewsArticle $article): JsonResponse
    {
        $article->delete();

        return response()->json([
            'message' => 'News article deleted successfully.',
        ]);
    }
}
