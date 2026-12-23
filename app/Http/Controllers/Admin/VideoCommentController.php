<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\VideoComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoCommentController extends Controller
{
    use AuthorizesAdminPermission;

    private const PER_PAGE = 25;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'video_comments.view');

        $status = $request->string('status')->toString();
        $search = trim($request->string('search')->toString());

        $page = VideoComment::query()
            ->with([
                'user' => fn ($query) => $query->select('id', 'name', 'email')->with('roles:id,name'),
                'parent:id,body,user_id',
                'parent.user:id,name',
                'video:id,title,sub_chapter_id',
                'video.subChapter:id,title,chapter_id',
                'video.subChapter.chapter:id,chapter_name,slug',
            ])
            ->when(
                $request->filled('video_id'),
                fn ($query) => $query->where('sub_chapter_video_id', $request->integer('video_id')),
            )
            ->when(
                $request->filled('chapter_id'),
                fn ($query) => $query->whereHas(
                    'video.subChapter',
                    fn ($q) => $q->where('chapter_id', $request->integer('chapter_id')),
                ),
            )
            ->when($status === 'hidden', fn ($query) => $query->where('is_hidden', true))
            ->when($status === 'visible', fn ($query) => $query->where('is_hidden', false))
            ->when($search !== '', fn ($query) => $query->where('body', 'like', '%'.$search.'%'))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (VideoComment $comment) => $this->payload($comment))
                ->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function hide(Request $request, VideoComment $comment): JsonResponse
    {
        return $this->setHidden($request, $comment, true);
    }

    public function unhide(Request $request, VideoComment $comment): JsonResponse
    {
        return $this->setHidden($request, $comment, false);
    }

    public function destroy(Request $request, VideoComment $comment): JsonResponse
    {
        $this->authorizePermission($request, 'video_comments.moderate');

        $comment->delete();

        return response()->json(null, 204);
    }

    private function setHidden(Request $request, VideoComment $comment, bool $hidden): JsonResponse
    {
        $this->authorizePermission($request, 'video_comments.moderate');

        $comment->forceFill(['is_hidden' => $hidden])->save();

        return response()->json(['id' => $comment->id, 'is_hidden' => $hidden]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(VideoComment $comment): array
    {
        $chapter = $comment->video?->subChapter?->chapter;

        return [
            'id' => $comment->id,
            'parent_id' => $comment->parent_id,
            'body' => $comment->body,
            'is_hidden' => (bool) $comment->is_hidden,
            'is_teacher' => (bool) $comment->user?->roles->contains('name', 'admin'),
            'user' => [
                'id' => $comment->user?->id,
                'name' => $comment->user?->name ?? 'Deleted user',
                'email' => $comment->user?->email,
            ],
            'parent' => $comment->parent ? [
                'id' => $comment->parent->id,
                'body' => $comment->parent->body,
                'user_name' => $comment->parent->user?->name,
            ] : null,
            'video' => [
                'id' => $comment->video?->id,
                'title' => $comment->video?->title,
            ],
            'lesson_title' => $comment->video?->subChapter?->title,
            'course' => $chapter ? [
                'id' => $chapter->id,
                'name' => $chapter->chapter_name,
                'slug' => $chapter->slug,
            ] : null,
            'edited_at' => optional($comment->edited_at)->toIso8601String(),
            'created_at' => optional($comment->created_at)->toIso8601String(),
        ];
    }
}
