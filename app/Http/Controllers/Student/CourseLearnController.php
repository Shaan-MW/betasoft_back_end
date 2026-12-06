<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\SubChapterVideo;
use App\Models\VideoProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseLearnController extends Controller
{
    public function show(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $chapter = $this->ownedChapter($user->id, $slug);

        $chapter->load([
            'grade:id,title',
            'subChapters.videos',
        ]);

        $videoIds = $chapter->subChapters
            ->flatMap(fn ($sub) => $sub->videos->pluck('id'))
            ->values()
            ->all();

        $progressByVideo = VideoProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('sub_chapter_video_id', $videoIds)
            ->get()
            ->keyBy('sub_chapter_video_id');

        $totalVideos = count($videoIds);
        $completedVideos = $progressByVideo->where('is_completed', true)->count();
        $percent = $totalVideos > 0 ? (int) round(($completedVideos / $totalVideos) * 100) : 0;

        $lessons = $chapter->subChapters->map(function ($sub) use ($progressByVideo) {
            $videos = $sub->videos->map(function (SubChapterVideo $video) use ($progressByVideo) {
                /** @var VideoProgress|null $progress */
                $progress = $progressByVideo->get($video->id);

                return [
                    'id' => $video->id,
                    'title' => $video->title,
                    'description' => $video->description,
                    'thumbnail_url' => $video->thumbnail_url,
                    'video_path' => $video->video_path,
                    'duration_seconds' => $video->duration_seconds,
                    'is_free_preview' => (bool) $video->is_free_preview,
                    'sort_order' => $video->sort_order,
                    'progress' => [
                        'watched_seconds' => (int) ($progress?->watched_seconds ?? 0),
                        'is_completed' => (bool) ($progress?->is_completed ?? false),
                        'completed_at' => optional($progress?->completed_at)->toIso8601String(),
                        'last_watched_at' => optional($progress?->last_watched_at)->toIso8601String(),
                    ],
                ];
            })->values()->all();

            $videoCount = count($videos);
            $completedCount = collect($videos)->where('progress.is_completed', true)->count();

            return [
                'id' => $sub->id,
                'title' => $sub->title,
                'description' => $sub->description,
                'thumbnail_url' => $sub->thumbnail_url,
                'sort_order' => $sub->sort_order,
                'videos_count' => $videoCount,
                'completed_videos_count' => $completedCount,
                'is_completed' => $videoCount > 0 && $completedCount === $videoCount,
                'videos' => $videos,
            ];
        })->values()->all();

        $continueVideoId = null;
        foreach ($lessons as $lesson) {
            foreach ($lesson['videos'] as $video) {
                if (! $video['progress']['is_completed']) {
                    $continueVideoId = $video['id'];
                    break 2;
                }
            }
        }

        if ($continueVideoId === null && $totalVideos > 0) {
            $continueVideoId = $lessons[0]['videos'][0]['id'] ?? null;
        }

        return response()->json([
            'id' => $chapter->id,
            'chapter_name' => $chapter->chapter_name,
            'slug' => $chapter->slug,
            'description' => $chapter->description,
            'thumbnail_url' => $chapter->thumbnail_url,
            'grade_name' => $chapter->grade?->title,
            'progress' => [
                'total_videos' => $totalVideos,
                'completed_videos' => $completedVideos,
                'percent' => $percent,
                'is_completed' => $totalVideos > 0 && $completedVideos === $totalVideos,
                'continue_video_id' => $continueVideoId,
            ],
            'lessons' => $lessons,
        ]);
    }

    public function updateProgress(Request $request, string $slug, SubChapterVideo $video): JsonResponse
    {
        $user = $request->user();
        $chapter = $this->ownedChapter($user->id, $slug);
        $this->assertVideoBelongsToChapter($video, $chapter->id);

        $data = $request->validate([
            'watched_seconds' => ['required', 'integer', 'min:0'],
            'is_completed' => ['sometimes', 'boolean'],
        ]);

        $watched = (int) $data['watched_seconds'];
        $duration = $video->duration_seconds ? (int) $video->duration_seconds : null;
        $markComplete = (bool) ($data['is_completed'] ?? false);

        // Always keep student watch time within the video's configured duration.
        if ($duration !== null && $duration > 0) {
            $watched = min($watched, $duration);
        }

        if (! $markComplete && $duration !== null && $duration > 0) {
            $markComplete = $watched >= (int) ceil($duration * 0.9);
        }

        $progress = VideoProgress::query()->firstOrNew([
            'user_id' => $user->id,
            'sub_chapter_video_id' => $video->id,
        ]);

        $progress->watched_seconds = max((int) $progress->watched_seconds, $watched);
        if ($duration !== null && $duration > 0) {
            $progress->watched_seconds = min((int) $progress->watched_seconds, $duration);
        }
        $progress->last_watched_at = now();

        if ($markComplete && ! $progress->is_completed) {
            $progress->is_completed = true;
            $progress->completed_at = now();
            if ($duration !== null && $duration > 0) {
                $progress->watched_seconds = $duration;
            }
        }

        $progress->save();

        return response()->json([
            'video_id' => $video->id,
            'watched_seconds' => (int) $progress->watched_seconds,
            'is_completed' => (bool) $progress->is_completed,
            'completed_at' => optional($progress->completed_at)->toIso8601String(),
            'last_watched_at' => optional($progress->last_watched_at)->toIso8601String(),
        ]);
    }

    private function ownedChapter(int $userId, string $slug): Chapter
    {
        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->firstOrFail();

        $owned = CoursePurchase::query()
            ->where('user_id', $userId)
            ->where('chapter_id', $chapter->id)
            ->where('status', CoursePurchase::STATUS_COMPLETED)
            ->exists();

        if (! $owned) {
            abort(response()->json([
                'message' => 'Purchase this course to access lessons and videos.',
            ], 403));
        }

        return $chapter;
    }

    private function assertVideoBelongsToChapter(SubChapterVideo $video, int $chapterId): void
    {
        $video->loadMissing('subChapter:id,chapter_id');

        if ((int) $video->subChapter?->chapter_id !== $chapterId) {
            abort(response()->json([
                'message' => 'Video does not belong to this course.',
            ], 404));
        }
    }
}
