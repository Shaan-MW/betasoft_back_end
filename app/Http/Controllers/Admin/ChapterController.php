<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\Chapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ChapterController extends Controller
{
    use AuthorizesAdminPermission;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'chapters.view');

        $chapters = Chapter::query()
            ->with('grade:id,title')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Chapter $chapter) => $this->payload($chapter))
            ->values();

        return response()->json($chapters);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'chapters.create');

        $data = $this->validated($request);

        $nextOrder = (int) Chapter::query()->max('sort_order');

        $chapter = Chapter::query()->create([
            ...$data,
            'slug' => $this->uniqueSlug($data['chapter_name'], $data['grade_id']),
            'thumbnail_url' => $this->storeThumbnail($request->file('thumbnail')),
            'sort_order' => $nextOrder + 1,
        ]);

        return response()->json($this->payload($chapter->load('grade:id,title')), 201);
    }

    public function show(Request $request, Chapter $chapter): JsonResponse
    {
        $this->authorizePermission($request, 'chapters.view');

        return response()->json($this->payload($chapter->load('grade:id,title')));
    }

    public function update(Request $request, Chapter $chapter): JsonResponse
    {
        $this->authorizePermission($request, 'chapters.update');

        $data = $this->validated($request, $chapter);

        $thumbnail = $chapter->thumbnail_url;
        if ($request->hasFile('thumbnail')) {
            $this->deleteThumbnail($chapter->thumbnail_url);
            $thumbnail = $this->storeThumbnail($request->file('thumbnail'));
        }

        $chapter->update([
            ...$data,
            'slug' => $this->uniqueSlug($data['chapter_name'], $data['grade_id'], $chapter->id),
            'thumbnail_url' => $thumbnail,
        ]);

        return response()->json($this->payload($chapter->fresh()->load('grade:id,title')));
    }

    public function destroy(Request $request, Chapter $chapter): JsonResponse
    {
        $this->authorizePermission($request, 'chapters.delete');

        $this->deleteThumbnail($chapter->thumbnail_url);
        $chapter->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Chapter $chapter = null): array
    {
        $data = $request->validate([
            'grade_id' => ['required', 'integer', Rule::exists('grades', 'id')],
            'medium' => ['required', 'string', Rule::in(Chapter::MEDIUMS)],
            'chapter_name' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'video_url' => ['required', 'url', 'max:2048'],
            'price' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'is_published' => ['required', 'boolean'],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sort_order' => $chapter === null
                ? ['prohibited']
                : ['required', 'integer', 'min:0'],
        ]);

        return [
            'grade_id' => (int) $data['grade_id'],
            'medium' => $data['medium'],
            'chapter_name' => $data['chapter_name'],
            'description' => $data['description'] ?? null,
            'video_url' => $data['video_url'],
            'price' => number_format((float) $data['price'], 2, '.', ''),
            'is_published' => $request->boolean('is_published'),
            ...($chapter === null ? [] : ['sort_order' => (int) $data['sort_order']]),
        ];
    }

    private function slugFromName(string $name): string
    {
        $slug = strtolower($name);
        $slug = preg_replace('/\s+/', '_', $slug) ?? '';
        $slug = preg_replace('/[^a-z0-9_]/', '', $slug) ?? '';
        $slug = preg_replace('/_+/', '_', $slug) ?? '';
        $slug = trim($slug, '_');

        if ($slug === '') {
            $slug = 'chapter';
        }

        return substr($slug, 0, 200);
    }

    private function uniqueSlug(string $name, int $gradeId, ?int $ignoreId = null): string
    {
        $base = $this->slugFromName($name);
        $slug = $base;
        $suffix = 2;

        while (
            Chapter::query()
                ->where('grade_id', $gradeId)
                ->where('slug', $slug)
                ->when($ignoreId !== null, fn ($query) => $query->where('id', '!=', $ignoreId))
                ->exists()
        ) {
            $slug = substr($base, 0, 200).'_'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    private function storeThumbnail(?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }

        $path = $file->store('chapters', 'public');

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
    private function payload(Chapter $chapter): array
    {
        return [
            'id' => $chapter->id,
            'grade_id' => $chapter->grade_id,
            'grade_name' => $chapter->grade?->title,
            'medium' => $chapter->medium,
            'chapter_name' => $chapter->chapter_name,
            'slug' => $chapter->slug,
            'description' => $chapter->description,
            'thumbnail_url' => $chapter->thumbnail_url,
            'video_url' => $chapter->video_url,
            'sort_order' => $chapter->sort_order,
            'price' => number_format((float) $chapter->price, 2, '.', ''),
            'is_published' => $chapter->is_published,
            'created_at' => $chapter->created_at,
            'updated_at' => $chapter->updated_at,
        ];
    }
}
