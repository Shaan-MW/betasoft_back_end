<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\Grade;
use App\Models\SubChapterVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $limit = $request->integer('limit', 0);
        $sort = $request->string('sort')->toString();
        $medium = strtolower($request->string('medium')->toString());
        $search = trim($request->string('q')->toString());

        $query = Chapter::query()
            ->where('is_published', true)
            ->with('grade:id,title')
            ->withCount(['subChapters', 'videos'])
            ->when(
                $request->integer('grade_id') > 0,
                fn ($q) => $q->where('grade_id', $request->integer('grade_id')),
            )
            ->when(
                in_array($medium, Chapter::MEDIUMS, true),
                fn ($q) => $q->where('medium', $medium),
            )
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
                $q->where(function ($inner) use ($like) {
                    $inner->where('chapter_name', 'like', $like)
                        ->orWhere('description', 'like', $like)
                        ->orWhereHas('grade', fn ($grade) => $grade->where('title', 'like', $like));
                });
            });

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

    public function filters(): JsonResponse
    {
        $grades = Grade::query()
            ->whereHas('chapters', fn ($query) => $query->where('is_published', true))
            ->orderBy('title')
            ->get(['id', 'title'])
            ->map(fn (Grade $grade) => ['id' => $grade->id, 'title' => $grade->title])
            ->values();

        return response()->json([
            'grades' => $grades,
            'mediums' => Chapter::MEDIUMS,
        ]);
    }

    public function show(string $slug): JsonResponse
    {
        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with(['grade:id,title', 'subChapters.videos'])
            ->withCount(['subChapters', 'videos'])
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
            'grade_id' => $chapter->grade_id,
            'grade_name' => $chapter->grade?->title,
            'medium' => $chapter->medium,
            'price' => number_format((float) $chapter->price, 2, '.', ''),
            'sub_chapters_count' => (int) $chapter->sub_chapters_count,
            'videos_count' => (int) ($chapter->videos_count ?? 0),
            'sort_order' => $chapter->sort_order,
        ];
    }

    /**
     * Lesson video URLs are only exposed for free previews; paid videos stay behind the purchase check.
     *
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
                    'videos' => $sub->videos
                        ->map(fn (SubChapterVideo $video) => [
                            'id' => $video->id,
                            'title' => $video->title,
                            'duration_seconds' => $video->duration_seconds,
                            'is_free_preview' => (bool) $video->is_free_preview,
                            'thumbnail_url' => $video->is_free_preview ? $video->thumbnail_url : null,
                            'video_path' => $video->is_free_preview ? $video->video_path : null,
                        ])
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
        ];
    }
}
