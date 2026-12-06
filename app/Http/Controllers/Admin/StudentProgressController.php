<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CoursePurchase;
use App\Models\SubChapterVideo;
use App\Models\User;
use App\Models\VideoProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StudentProgressController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        if ($request->user() === null || ! $request->user()->hasRole('admin')) {
            abort(403);
        }

        $students = User::role('student')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'user_account_status']);

        $purchases = CoursePurchase::query()
            ->where('status', CoursePurchase::STATUS_COMPLETED)
            ->with(['chapter:id,chapter_name,slug'])
            ->get(['id', 'user_id', 'chapter_id', 'purchased_at']);

        $purchasesByUser = $purchases->groupBy('user_id');
        $chapterIds = $purchases->pluck('chapter_id')->unique()->values();

        $videosByChapter = $chapterIds->isEmpty()
            ? collect()
            : SubChapterVideo::query()
                ->whereHas('subChapter', function ($query) use ($chapterIds) {
                    $query->whereIn('chapter_id', $chapterIds);
                })
                ->with('subChapter:id,chapter_id')
                ->get(['id', 'sub_chapter_id'])
                ->groupBy(fn (SubChapterVideo $video) => $video->subChapter?->chapter_id);

        $progressRows = VideoProgress::query()
            ->whereIn('user_id', $students->pluck('id'))
            ->get(['user_id', 'sub_chapter_video_id', 'watched_seconds', 'is_completed', 'last_watched_at']);

        $progressByUser = $progressRows->groupBy('user_id');

        $payload = $students->map(function (User $student) use ($purchasesByUser, $videosByChapter, $progressByUser) {
            $owned = $purchasesByUser->get($student->id, collect());
            $ownedChapterIds = $owned->pluck('chapter_id')->unique()->values();

            $ownedVideoIds = $ownedChapterIds
                ->flatMap(fn ($chapterId) => $videosByChapter->get($chapterId, collect())->pluck('id'))
                ->unique()
                ->values();

            $userProgress = $progressByUser->get($student->id, collect())
                ->filter(fn (VideoProgress $row) => $ownedVideoIds->contains($row->sub_chapter_video_id));

            $totalVideos = $ownedVideoIds->count();
            $completedVideos = $userProgress->where('is_completed', true)->count();
            $watchedSeconds = (int) $userProgress->sum('watched_seconds');
            $percent = $totalVideos > 0 ? (int) round(($completedVideos / $totalVideos) * 100) : 0;
            $lastWatched = $userProgress
                ->pluck('last_watched_at')
                ->filter()
                ->sortDesc()
                ->first();

            $courses = $owned->map(function (CoursePurchase $purchase) use ($videosByChapter, $userProgress) {
                $chapterVideos = $videosByChapter->get($purchase->chapter_id, collect());
                $videoIds = $chapterVideos->pluck('id');
                $courseProgress = $userProgress->filter(
                    fn (VideoProgress $row) => $videoIds->contains($row->sub_chapter_video_id)
                );
                $total = $videoIds->count();
                $completed = $courseProgress->where('is_completed', true)->count();

                return [
                    'chapter_id' => $purchase->chapter_id,
                    'chapter_name' => $purchase->chapter?->chapter_name,
                    'slug' => $purchase->chapter?->slug,
                    'total_videos' => $total,
                    'completed_videos' => $completed,
                    'percent' => $total > 0 ? (int) round(($completed / $total) * 100) : 0,
                ];
            })->values()->all();

            return [
                'id' => $student->id,
                'name' => $student->name,
                'email' => $student->email,
                'status' => $student->user_account_status,
                'enrolled_courses' => $owned->count(),
                'total_videos' => $totalVideos,
                'completed_videos' => $completedVideos,
                'percent' => $percent,
                'view_hours' => round($watchedSeconds / 3600, 2),
                'last_watched_at' => optional($lastWatched)->toIso8601String(),
                'courses' => $courses,
            ];
        })->values();

        return response()->json($payload);
    }
}
