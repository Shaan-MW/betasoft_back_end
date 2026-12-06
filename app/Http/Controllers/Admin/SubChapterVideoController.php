<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\SubChapterVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SubChapterVideoController extends Controller
{
    use AuthorizesAdminPermission;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapter_videos.view');

        $videos = SubChapterVideo::query()
            ->with('subChapter:id,title,chapter_id')
            ->when(
                $request->filled('sub_chapter_id'),
                fn ($query) => $query->where('sub_chapter_id', $request->integer('sub_chapter_id')),
            )
            ->orderBy('sub_chapter_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SubChapterVideo $video) => $this->payload($video))
            ->values();

        return response()->json($videos);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapter_videos.create');

        $data = $this->validated($request);

        $nextOrder = (int) SubChapterVideo::query()
            ->where('sub_chapter_id', $data['sub_chapter_id'])
            ->max('sort_order');

        $video = SubChapterVideo::query()->create([
            ...$data,
            'thumbnail_url' => $this->storeThumbnail($request->file('thumbnail')),
            'sort_order' => $nextOrder + 1,
        ]);

        return response()->json(
            $this->payload($video->load('subChapter:id,title,chapter_id')),
            201,
        );
    }

    public function show(Request $request, SubChapterVideo $subChapterVideo): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapter_videos.view');

        return response()->json(
            $this->payload($subChapterVideo->load('subChapter:id,title,chapter_id')),
        );
    }

    public function update(Request $request, SubChapterVideo $subChapterVideo): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapter_videos.update');

        $data = $this->validated($request, $subChapterVideo);

        $thumbnail = $subChapterVideo->thumbnail_url;
        if ($request->hasFile('thumbnail')) {
            $this->deleteThumbnail($subChapterVideo->thumbnail_url);
            $thumbnail = $this->storeThumbnail($request->file('thumbnail'));
        }

        $subChapterVideo->update([
            ...$data,
            'thumbnail_url' => $thumbnail,
        ]);

        return response()->json(
            $this->payload($subChapterVideo->fresh()->load('subChapter:id,title,chapter_id')),
        );
    }

    public function destroy(Request $request, SubChapterVideo $subChapterVideo): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapter_videos.delete');

        $this->deleteThumbnail($subChapterVideo->thumbnail_url);
        $subChapterVideo->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SubChapterVideo $video = null): array
    {
        $data = $request->validate([
            'sub_chapter_id' => ['required', 'integer', Rule::exists('sub_chapters', 'id')],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'video_path' => ['required', 'url', 'max:512'],
            'duration_seconds' => ['nullable', 'integer', 'min:0'],
            'is_free_preview' => ['required', 'boolean'],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sort_order' => $video === null
                ? ['prohibited']
                : ['required', 'integer', 'min:0'],
        ]);

        return [
            'sub_chapter_id' => (int) $data['sub_chapter_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'video_path' => $data['video_path'],
            'duration_seconds' => isset($data['duration_seconds']) ? (int) $data['duration_seconds'] : null,
            'is_free_preview' => $request->boolean('is_free_preview'),
            ...($video === null ? [] : ['sort_order' => (int) $data['sort_order']]),
        ];
    }

    private function storeThumbnail(?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }

        $path = $file->store('sub-chapter-videos', 'public');

        return Storage::disk('public')->url($path);
    }

    private function deleteThumbnail(?string $url): void
    {
        if ($url === null || $url === '') {
            return;
        }

        $prefix = rtrim(Storage::disk('public')->url(''), '/').'/';
        if (! str_starts_with($url, $prefix)) {
            return;
        }

        Storage::disk('public')->delete(substr($url, strlen($prefix)));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(SubChapterVideo $video): array
    {
        return [
            'id' => $video->id,
            'sub_chapter_id' => $video->sub_chapter_id,
            'sub_chapter_title' => $video->subChapter?->title,
            'title' => $video->title,
            'description' => $video->description,
            'thumbnail_url' => $video->thumbnail_url,
            'video_path' => $video->video_path,
            'duration_seconds' => $video->duration_seconds,
            'is_free_preview' => $video->is_free_preview,
            'sort_order' => $video->sort_order,
            'created_at' => $video->created_at,
            'updated_at' => $video->updated_at,
        ];
    }
}
