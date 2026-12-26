<?php

namespace App\Support;

use App\Models\Chapter;
use App\Models\SubChapterVideo;
use App\Models\User;
use App\Models\VideoProgress;
use Illuminate\Support\Collection;

class CourseCompletion
{
    public static function isCompleted(User $user, Chapter $chapter): bool
    {
        $videoIds = self::videoIds($chapter);

        if ($videoIds->isEmpty()) {
            return false;
        }

        $completed = VideoProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('sub_chapter_video_id', $videoIds)
            ->where('is_completed', true)
            ->count();

        return $completed === $videoIds->count();
    }

    /**
     * @return Collection<int, int>
     */
    public static function videoIds(Chapter $chapter): Collection
    {
        $chapter->loadMissing('subChapters:id,chapter_id');

        return SubChapterVideo::query()
            ->whereIn('sub_chapter_id', $chapter->subChapters->pluck('id'))
            ->pluck('id');
    }
}
