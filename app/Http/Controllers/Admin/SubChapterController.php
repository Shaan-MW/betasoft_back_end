<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\SubChapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class SubChapterController extends Controller
{
    use AuthorizesAdminPermission;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapters.view');

        $subChapters = SubChapter::query()
            ->with('chapter:id,chapter_name')
            ->when(
                $request->filled('chapter_id'),
                fn ($query) => $query->where('chapter_id', $request->integer('chapter_id')),
            )
            ->orderBy('chapter_id')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SubChapter $subChapter) => $this->payload($subChapter))
            ->values();

        return response()->json($subChapters);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapters.create');

        $data = $this->validated($request);

        $nextOrder = (int) SubChapter::query()
            ->where('chapter_id', $data['chapter_id'])
            ->max('sort_order');

        $subChapter = SubChapter::query()->create([
            ...$data,
            'thumbnail_url' => $this->storeThumbnail($request->file('thumbnail')),
            'sort_order' => $nextOrder + 1,
        ]);

        return response()->json($this->payload($subChapter->load('chapter:id,chapter_name')), 201);
    }

    public function show(Request $request, SubChapter $subChapter): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapters.view');

        return response()->json($this->payload($subChapter->load('chapter:id,chapter_name')));
    }

    public function update(Request $request, SubChapter $subChapter): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapters.update');

        $data = $this->validated($request, $subChapter);

        $thumbnail = $subChapter->thumbnail_url;
        if ($request->hasFile('thumbnail')) {
            $this->deleteThumbnail($subChapter->thumbnail_url);
            $thumbnail = $this->storeThumbnail($request->file('thumbnail'));
        }

        $subChapter->update([
            ...$data,
            'thumbnail_url' => $thumbnail,
        ]);

        return response()->json($this->payload($subChapter->fresh()->load('chapter:id,chapter_name')));
    }

    public function destroy(Request $request, SubChapter $subChapter): JsonResponse
    {
        $this->authorizePermission($request, 'sub_chapters.delete');

        $this->deleteThumbnail($subChapter->thumbnail_url);
        $subChapter->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SubChapter $subChapter = null): array
    {
        $data = $request->validate([
            'chapter_id' => ['required', 'integer', Rule::exists('chapters', 'id')],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'thumbnail' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'sort_order' => $subChapter === null
                ? ['prohibited']
                : ['required', 'integer', 'min:0'],
        ]);

        return [
            'chapter_id' => (int) $data['chapter_id'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            ...($subChapter === null ? [] : ['sort_order' => (int) $data['sort_order']]),
        ];
    }

    private function storeThumbnail(?UploadedFile $file): ?string
    {
        if ($file === null) {
            return null;
        }

        $path = $file->store('sub-chapters', 'public');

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
    private function payload(SubChapter $subChapter): array
    {
        return [
            'id' => $subChapter->id,
            'chapter_id' => $subChapter->chapter_id,
            'chapter_name' => $subChapter->chapter?->chapter_name,
            'title' => $subChapter->title,
            'description' => $subChapter->description,
            'thumbnail_url' => $subChapter->thumbnail_url,
            'sort_order' => $subChapter->sort_order,
            'created_at' => $subChapter->created_at,
            'updated_at' => $subChapter->updated_at,
        ];
    }
}
