<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\Grade;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GradeController extends Controller
{
    use AuthorizesAdminPermission;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'grades.view');

        $grades = Grade::query()
            ->orderBy('title')
            ->get()
            ->map(fn (Grade $grade) => $this->payload($grade))
            ->values();

        return response()->json($grades);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'grades.create');

        $data = $this->validated($request);

        $grade = Grade::query()->create($data);

        return response()->json($this->payload($grade), 201);
    }

    public function show(Request $request, Grade $grade): JsonResponse
    {
        $this->authorizePermission($request, 'grades.view');

        return response()->json($this->payload($grade));
    }

    public function update(Request $request, Grade $grade): JsonResponse
    {
        $this->authorizePermission($request, 'grades.update');

        $grade->update($this->validated($request, $grade));

        return response()->json($this->payload($grade->fresh()));
    }

    public function destroy(Request $request, Grade $grade): JsonResponse
    {
        $this->authorizePermission($request, 'grades.delete');

        $grade->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array{id: int, title: string, slug: string, description: string|null, created_at: mixed, updated_at: mixed}
     */
    private function payload(Grade $grade): array
    {
        return [
            'id' => $grade->id,
            'title' => $grade->title,
            'slug' => $grade->slug,
            'description' => $grade->description,
            'created_at' => $grade->created_at,
            'updated_at' => $grade->updated_at,
        ];
    }

    /**
     * @return array{title: string, slug: string, description: string|null}
     */
    private function validated(Request $request, ?Grade $grade = null): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => [
                'nullable',
                'string',
                'max:160',
                Rule::unique('grades', 'slug')->ignore($grade?->id),
            ],
            'description' => ['nullable', 'string'],
        ]);

        $slug = isset($data['slug']) && is_string($data['slug']) && $data['slug'] !== ''
            ? Str::slug($data['slug'])
            : Str::slug($data['title']);

        if ($slug === '') {
            $slug = 'grade';
        }

        $uniqueSlug = $slug;
        $suffix = 1;
        while (
            Grade::query()
                ->where('slug', $uniqueSlug)
                ->when($grade !== null, fn ($query) => $query->where('id', '!=', $grade->id))
                ->exists()
        ) {
            $uniqueSlug = $slug.'-'.$suffix;
            $suffix++;
        }

        return [
            'title' => $data['title'],
            'slug' => $uniqueSlug,
            'description' => $data['description'] ?? null,
        ];
    }

}
