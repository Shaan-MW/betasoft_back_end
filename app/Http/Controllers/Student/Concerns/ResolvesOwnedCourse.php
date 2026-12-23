<?php

namespace App\Http\Controllers\Student\Concerns;

use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\SubChapterVideo;
use App\Models\User;

trait ResolvesOwnedCourse
{
    private function ownedChapter(User $user, string $slug): Chapter
    {
        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->firstOrFail();

        if ($user->hasRole('admin')) {
            return $chapter;
        }

        $owned = CoursePurchase::query()
            ->where('user_id', $user->id)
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
