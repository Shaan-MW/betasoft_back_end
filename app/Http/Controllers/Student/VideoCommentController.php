<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Student\Concerns\ResolvesOwnedCourse;
use App\Models\SubChapterVideo;
use App\Models\User;
use App\Models\VideoComment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VideoCommentController extends Controller
{
    use ResolvesOwnedCourse;

    private const PER_PAGE = 20;

    public function index(Request $request, string $slug, SubChapterVideo $video): JsonResponse
    {
        $user = $request->user();
        $this->resolveVideo($user, $slug, $video);
        $isModerator = $this->isModerator($user);

        $page = VideoComment::query()
            ->where('sub_chapter_video_id', $video->id)
            ->whereNull('parent_id')
            ->when(! $isModerator, fn ($query) => $query->where('is_hidden', false))
            ->with([
                'user' => fn ($query) => $query->select('id', 'name')->with('roles:id,name'),
                'replies' => fn ($query) => $query->when(! $isModerator, fn ($q) => $q->where('is_hidden', false)),
                'replies.user' => fn ($query) => $query->select('id', 'name')->with('roles:id,name'),
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (VideoComment $comment) => $this->payload($comment, $user))
                ->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    public function store(Request $request, string $slug, SubChapterVideo $video): JsonResponse
    {
        $user = $request->user();
        $this->resolveVideo($user, $slug, $video);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
            'parent_id' => ['nullable', 'integer'],
        ]);

        $body = trim($data['body']);
        if ($body === '') {
            return response()->json([
                'message' => 'Write something before posting.',
                'errors' => ['body' => ['Write something before posting.']],
            ], 422);
        }

        $parentId = null;
        if (! empty($data['parent_id'])) {
            $parent = VideoComment::query()
                ->where('sub_chapter_video_id', $video->id)
                ->find($data['parent_id']);

            if ($parent === null) {
                return response()->json([
                    'message' => 'The comment you are replying to was not found.',
                    'errors' => ['parent_id' => ['The comment you are replying to was not found.']],
                ], 422);
            }

            $parentId = $parent->parent_id ?? $parent->id;
        }

        $comment = VideoComment::query()->create([
            'sub_chapter_video_id' => $video->id,
            'user_id' => $user->id,
            'parent_id' => $parentId,
            'body' => $body,
        ]);

        $comment->load(['user' => fn ($query) => $query->select('id', 'name')->with('roles:id,name')]);
        $comment->setRelation('replies', collect());

        return response()->json($this->payload($comment, $user), 201);
    }

    public function update(Request $request, string $slug, SubChapterVideo $video, VideoComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->resolveVideo($user, $slug, $video);
        $this->assertCommentOnVideo($comment, $video);

        if ($comment->user_id !== $user->id) {
            abort(403);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $body = trim($data['body']);
        if ($body === '') {
            return response()->json([
                'message' => 'Write something before saving.',
                'errors' => ['body' => ['Write something before saving.']],
            ], 422);
        }

        if ($body !== $comment->body) {
            $comment->forceFill(['body' => $body, 'edited_at' => now()])->save();
        }

        $comment->load([
            'user' => fn ($query) => $query->select('id', 'name')->with('roles:id,name'),
            'replies' => fn ($query) => $query->when(! $this->isModerator($user), fn ($q) => $q->where('is_hidden', false)),
            'replies.user' => fn ($query) => $query->select('id', 'name')->with('roles:id,name'),
        ]);

        return response()->json($this->payload($comment, $user));
    }

    public function destroy(Request $request, string $slug, SubChapterVideo $video, VideoComment $comment): JsonResponse
    {
        $user = $request->user();
        $this->resolveVideo($user, $slug, $video);
        $this->assertCommentOnVideo($comment, $video);

        if ($comment->user_id !== $user->id && ! $this->isModerator($user)) {
            abort(403);
        }

        $comment->delete();

        return response()->json(null, 204);
    }

    private function resolveVideo(User $user, string $slug, SubChapterVideo $video): void
    {
        $chapter = $this->ownedChapter($user, $slug);
        $this->assertVideoBelongsToChapter($video, $chapter->id);
    }

    private function assertCommentOnVideo(VideoComment $comment, SubChapterVideo $video): void
    {
        if ($comment->sub_chapter_video_id !== $video->id) {
            abort(404);
        }
    }

    private function isModerator(User $user): bool
    {
        return $user->can('video_comments.moderate');
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(VideoComment $comment, User $viewer): array
    {
        $payload = [
            'id' => $comment->id,
            'parent_id' => $comment->parent_id,
            'body' => $comment->body,
            'user' => [
                'id' => $comment->user?->id,
                'name' => $comment->user?->name ?? 'Deleted user',
            ],
            'is_teacher' => (bool) $comment->user?->roles->contains('name', 'admin'),
            'is_mine' => $comment->user_id === $viewer->id,
            'is_hidden' => (bool) $comment->is_hidden,
            'edited_at' => optional($comment->edited_at)->toIso8601String(),
            'created_at' => optional($comment->created_at)->toIso8601String(),
        ];

        if ($comment->parent_id === null) {
            $payload['replies'] = $comment->replies
                ->map(fn (VideoComment $reply) => $this->payload($reply, $viewer))
                ->values()
                ->all();
        }

        return $payload;
    }
}
