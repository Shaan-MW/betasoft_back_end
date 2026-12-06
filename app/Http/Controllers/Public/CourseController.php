<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = $request->integer('limit', 0);
        $sort = $request->string('sort')->toString();

        $query = Chapter::query()
            ->where('is_published', true)
            ->with('grade:id,title')
            ->withCount('subChapters');

        if ($sort === 'popular') {
            $query->withCount('purchases')
                ->orderByDesc('purchases_count')
                ->orderBy('sort_order')
                ->orderBy('id');
        } elseif ($sort === 'new') {
            $query->orderByDesc('created_at')->orderByDesc('id');
        } elseif ($sort === 'latest') {
            $query->orderByDesc('updated_at')->orderByDesc('id');
        } else {
            $query->orderBy('sort_order')->orderBy('id');
        }

        if ($limit > 0) {
            $query->limit(min($limit, 24));
        }

        $courses = $query
            ->get()
            ->map(fn (Chapter $chapter) => $this->cardPayload($chapter))
            ->values();

        return response()->json($courses);
    }

    public function show(string $slug): JsonResponse
    {
        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with(['grade:id,title', 'subChapters'])
            ->withCount('subChapters')
            ->firstOrFail();

        return response()->json($this->detailPayload($chapter));
    }

    /**
     * @return array<string, mixed>
     */
    private function cardPayload(Chapter $chapter): array
    {
        return [
            'id' => $chapter->id,
            'chapter_name' => $chapter->chapter_name,
            'slug' => $chapter->slug,
            'description' => $chapter->description,
            'thumbnail_url' => $chapter->thumbnail_url,
            'grade_name' => $chapter->grade?->title,
            'price' => number_format((float) $chapter->price, 2, '.', ''),
            'sub_chapters_count' => (int) $chapter->sub_chapters_count,
            'sort_order' => $chapter->sort_order,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function detailPayload(Chapter $chapter): array
    {
        return [
            ...$this->cardPayload($chapter),
            'video_url' => $chapter->video_url,
            'sub_chapters' => $chapter->subChapters
                ->map(fn ($sub) => [
                    'id' => $sub->id,
                    'title' => $sub->title,
                    'description' => $sub->description,
                    'thumbnail_url' => $sub->thumbnail_url,
                    'sort_order' => $sub->sort_order,
                ])
                ->values()
                ->all(),
        ];
    }
}
