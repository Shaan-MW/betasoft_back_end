<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\User;
use App\Models\VideoProgress;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function stats(Request $request): JsonResponse
    {
        $this->assertAdmin($request);

        return response()->json([
            'students' => User::role('student')->count(),
            'chapters' => Chapter::query()->count(),
            'published_chapters' => Chapter::query()->where('is_published', true)->count(),
            'pending_confirmations' => CoursePurchase::query()
                ->where('status', CoursePurchase::STATUS_AWAITING_CONFIRMATION)
                ->count(),
            'completed_purchases' => CoursePurchase::query()
                ->where('status', CoursePurchase::STATUS_COMPLETED)
                ->count(),
            'total_view_hours' => round(
                ((int) VideoProgress::query()->sum('watched_seconds')) / 3600,
                1
            ),
        ]);
    }

    public function viewHours(Request $request): JsonResponse
    {
        $this->assertAdmin($request);

        $days = min(max($request->integer('days', 14), 7), 60);
        $start = now()->startOfDay()->subDays($days - 1);

        $rows = VideoProgress::query()
            ->whereNotNull('last_watched_at')
            ->where('last_watched_at', '>=', $start)
            ->selectRaw('DATE(last_watched_at) as day')
            ->selectRaw('SUM(watched_seconds) as watched_seconds')
            ->groupBy(DB::raw('DATE(last_watched_at)'))
            ->orderBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        for ($i = 0; $i < $days; $i++) {
            $date = $start->copy()->addDays($i);
            $key = $date->toDateString();
            $seconds = (int) ($rows->get($key)?->watched_seconds ?? 0);

            $series[] = [
                'date' => $key,
                'label' => $date->format('M j'),
                'hours' => round($seconds / 3600, 2),
            ];
        }

        return response()->json([
            'days' => $days,
            'series' => $series,
            'total_hours' => round(collect($series)->sum('hours'), 2),
        ]);
    }

    public function topCourses(Request $request): JsonResponse
    {
        $this->assertAdmin($request);

        $limit = min(max($request->integer('limit', 5), 3), 10);

        $rows = VideoProgress::query()
            ->join('sub_chapter_videos', 'sub_chapter_videos.id', '=', 'video_progress.sub_chapter_video_id')
            ->join('sub_chapters', 'sub_chapters.id', '=', 'sub_chapter_videos.sub_chapter_id')
            ->join('chapters', 'chapters.id', '=', 'sub_chapters.chapter_id')
            ->leftJoin('grades', 'grades.id', '=', 'chapters.grade_id')
            ->select([
                'chapters.id',
                'chapters.chapter_name',
                'chapters.slug',
                'grades.title as grade_name',
            ])
            ->selectRaw('SUM(video_progress.watched_seconds) as watched_seconds')
            ->selectRaw('COUNT(DISTINCT video_progress.user_id) as learners')
            ->groupBy('chapters.id', 'chapters.chapter_name', 'chapters.slug', 'grades.title')
            ->orderByDesc('watched_seconds')
            ->limit($limit)
            ->get();

        $maxSeconds = max(1, (int) ($rows->max('watched_seconds') ?? 1));

        $courses = $rows->map(function ($row) use ($maxSeconds) {
            $seconds = (int) $row->watched_seconds;

            return [
                'id' => (int) $row->id,
                'chapter_name' => $row->chapter_name,
                'slug' => $row->slug,
                'grade_name' => $row->grade_name,
                'learners' => (int) $row->learners,
                'view_hours' => round($seconds / 3600, 2),
                'share_percent' => (int) round(($seconds / $maxSeconds) * 100),
            ];
        })->values();

        return response()->json([
            'courses' => $courses,
        ]);
    }

    private function assertAdmin(Request $request): void
    {
        if ($request->user() === null || ! $request->user()->hasRole('admin')) {
            abort(403);
        }
    }
}
