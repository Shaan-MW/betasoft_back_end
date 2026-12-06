<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\SubChapter;
use App\Models\SubChapterVideo;
use Illuminate\Database\Seeder;

class BackfillThumbnailsSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private array $fallbackImages = [
        'https://images.unsplash.com/photo-1516321318423-f06f85e504b3?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1522202176988-66273c2fd55f?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1517694712202-14dd9538aa97?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1434030216411-0b793f4b4173?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1509062522246-3755977927d7?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1523240795612-9a054b0db644?auto=format&fit=crop&w=800&q=80',
        'https://images.unsplash.com/photo-1516321497487-e288fb19713f?auto=format&fit=crop&w=800&q=80',
    ];

    public function run(): void
    {
        $videoUpdated = 0;
        $subUpdated = 0;
        $chapterUpdated = 0;

        SubChapterVideo::query()->orderBy('id')->chunkById(200, function ($videos) use (&$videoUpdated) {
            foreach ($videos as $video) {
                $fromYoutube = $this->youtubeThumbnail($video->video_path);
                $next = $fromYoutube
                    ?? (filled($video->thumbnail_url) ? $video->thumbnail_url : null)
                    ?? $this->fallbackImages[$video->id % count($this->fallbackImages)];

                if ($video->thumbnail_url !== $next) {
                    $video->forceFill(['thumbnail_url' => $next])->save();
                    $videoUpdated++;
                }
            }
        });

        SubChapter::query()->with(['videos' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->orderBy('id')->chunkById(100, function ($subs) use (&$subUpdated) {
            foreach ($subs as $sub) {
                $thumb = $sub->videos->first(fn (SubChapterVideo $video) => filled($video->thumbnail_url))?->thumbnail_url
                    ?? $this->fallbackImages[$sub->id % count($this->fallbackImages)];

                if ($sub->thumbnail_url !== $thumb) {
                    $sub->forceFill(['thumbnail_url' => $thumb])->save();
                    $subUpdated++;
                }
            }
        });

        Chapter::query()->with(['subChapters.videos' => fn ($q) => $q->orderBy('sort_order')->orderBy('id')])->orderBy('id')->chunkById(50, function ($chapters) use (&$chapterUpdated) {
            foreach ($chapters as $chapter) {
                $thumb = null;

                foreach ($chapter->subChapters as $sub) {
                    if (filled($sub->thumbnail_url)) {
                        $thumb = $sub->thumbnail_url;
                        break;
                    }

                    $videoThumb = $sub->videos->first(fn (SubChapterVideo $video) => filled($video->thumbnail_url))?->thumbnail_url;
                    if ($videoThumb) {
                        $thumb = $videoThumb;
                        break;
                    }
                }

                $thumb ??= $this->fallbackImages[$chapter->id % count($this->fallbackImages)];

                if ($chapter->thumbnail_url !== $thumb) {
                    $chapter->forceFill(['thumbnail_url' => $thumb])->save();
                    $chapterUpdated++;
                }
            }
        });

        $this->command?->info("Updated thumbnails — chapters: {$chapterUpdated}, sub-chapters: {$subUpdated}, videos: {$videoUpdated}");
    }

    private function youtubeThumbnail(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $id = null;

        try {
            $parsed = parse_url($url);
            $host = strtolower(str_replace('www.', '', $parsed['host'] ?? ''));
            $path = $parsed['path'] ?? '';

            if ($host === 'youtu.be') {
                $id = trim($path, '/');
            } elseif (in_array($host, ['youtube.com', 'm.youtube.com', 'youtube-nocookie.com'], true)) {
                parse_str($parsed['query'] ?? '', $query);
                if (! empty($query['v'])) {
                    $id = $query['v'];
                } else {
                    $parts = array_values(array_filter(explode('/', $path)));
                    if (($parts[0] ?? null) === 'embed' || ($parts[0] ?? null) === 'shorts') {
                        $id = $parts[1] ?? null;
                    }
                }
            }
        } catch (\Throwable) {
            return null;
        }

        if (! is_string($id) || $id === '' || ! preg_match('/^[A-Za-z0-9_-]{6,}$/', $id)) {
            return null;
        }

        // Strip extra query fragments accidentally captured.
        $id = explode('?', $id)[0];

        return "https://img.youtube.com/vi/{$id}/hqdefault.jpg";
    }
}
