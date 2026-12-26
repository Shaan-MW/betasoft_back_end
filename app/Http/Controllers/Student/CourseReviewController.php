<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\CourseReview;
use App\Models\CourseReviewPrompt;
use App\Support\CourseCompletion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Lottery;

class CourseReviewController extends Controller
{
    public function prompt(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->assertStudent($user);

        $reason = $request->string('reason')->toString() === 'login' ? 'login' : 'complete';
        $slug = trim($request->string('slug')->toString());

        $chapter = $slug !== ''
            ? $this->ownedChapter($user, $slug)
            : $this->nextReviewableChapter($user, $reason === 'login');

        if (! $chapter || ! CourseCompletion::isCompleted($user, $chapter) || $this->hasReview($user->id, $chapter->id)) {
            return response()->json(['prompt' => null]);
        }

        $prompt = CourseReviewPrompt::query()->firstOrNew([
            'user_id' => $user->id,
            'chapter_id' => $chapter->id,
        ]);

        if ($reason === 'login') {
            if ($prompt->skipped_at && $prompt->skipped_at->gt(now()->subDays(14))) {
                return response()->json(['prompt' => null]);
            }

            if ($prompt->last_prompted_at && $prompt->last_prompted_at->gt(now()->subDay())) {
                return response()->json(['prompt' => null]);
            }

            if (! Lottery::odds(1, 3)->choose()) {
                return response()->json(['prompt' => null]);
            }
        } elseif ($prompt->skipped_at && $slug !== '') {
            // A skip on this visit is remembered by the page. A later visit can ask again
            // unless the student skipped within the last day.
            if ($prompt->skipped_at->gt(now()->subDay())) {
                return response()->json(['prompt' => null]);
            }
        }

        $prompt->last_prompted_at = now();
        $prompt->save();

        return response()->json([
            'prompt' => [
                'chapter_id' => $chapter->id,
                'slug' => $chapter->slug,
                'chapter_name' => $chapter->chapter_name,
            ],
        ]);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $this->assertStudent($user);
        $chapter = $this->ownedChapter($user, $slug);

        if (! CourseCompletion::isCompleted($user, $chapter)) {
            return response()->json([
                'message' => 'Finish the course before leaving a review.',
            ], 422);
        }

        if ($this->hasReview($user->id, $chapter->id)) {
            return response()->json([
                'message' => 'You have already reviewed this course.',
            ], 409);
        }

        $data = $request->validate([
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'body' => ['required', 'string', 'min:10', 'max:500'],
        ]);

        $review = CourseReview::query()->create([
            'user_id' => $user->id,
            'chapter_id' => $chapter->id,
            'display_name' => $user->name,
            'place' => null,
            'rating' => $data['rating'],
            'body' => trim($data['body']),
            'is_seed' => false,
            'is_hidden' => false,
        ]);

        return response()->json([
            'message' => 'Thank you for your review.',
            'review' => [
                'id' => $review->id,
                'rating' => $review->rating,
                'body' => $review->body,
            ],
        ], 201);
    }

    public function skip(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $this->assertStudent($user);
        $chapter = $this->ownedChapter($user, $slug);

        CourseReviewPrompt::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'chapter_id' => $chapter->id,
            ],
            [
                'skipped_at' => now(),
                'last_prompted_at' => now(),
            ],
        );

        return response()->json([
            'message' => 'Review skipped.',
        ]);
    }

    private function assertStudent(mixed $user): void
    {
        if (! $user->hasRole('student')) {
            abort(response()->json([
                'message' => 'Only student accounts can review a course.',
            ], 403));
        }
    }

    private function ownedChapter(mixed $user, string $slug): Chapter
    {
        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->firstOrFail();

        $owned = CoursePurchase::query()
            ->where('user_id', $user->id)
            ->where('chapter_id', $chapter->id)
            ->where('status', CoursePurchase::STATUS_COMPLETED)
            ->exists();

        if (! $owned) {
            abort(response()->json([
                'message' => 'Purchase this course before reviewing it.',
            ], 403));
        }

        return $chapter;
    }

    private function nextReviewableChapter(mixed $user, bool $respectSkip): ?Chapter
    {
        $chapterIds = CoursePurchase::query()
            ->where('user_id', $user->id)
            ->where('status', CoursePurchase::STATUS_COMPLETED)
            ->pluck('chapter_id');

        $reviewed = CourseReview::query()
            ->where('user_id', $user->id)
            ->pluck('chapter_id');

        $chapters = Chapter::query()
            ->whereIn('id', $chapterIds)
            ->where('is_published', true)
            ->whereNotIn('id', $reviewed)
            ->orderBy('id')
            ->get();

        foreach ($chapters as $chapter) {
            if (! CourseCompletion::isCompleted($user, $chapter)) {
                continue;
            }

            if ($respectSkip) {
                $skippedAt = CourseReviewPrompt::query()
                    ->where('user_id', $user->id)
                    ->where('chapter_id', $chapter->id)
                    ->value('skipped_at');

                if ($skippedAt && Carbon::parse($skippedAt)->gt(now()->subDays(14))) {
                    continue;
                }
            }

            return $chapter;
        }

        return null;
    }

    private function hasReview(int $userId, int $chapterId): bool
    {
        return CourseReview::query()
            ->where('user_id', $userId)
            ->where('chapter_id', $chapterId)
            ->exists();
    }
}
