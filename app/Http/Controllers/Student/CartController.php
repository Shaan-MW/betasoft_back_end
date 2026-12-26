<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\Chapter;
use App\Models\CoursePurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CartController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->assertActiveStudent($request->user());

        return response()->json($this->payload($request->user()->id));
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->assertActiveStudent($user);

        $slug = $request->validate([
            'slug' => ['required', 'string', 'max:220'],
        ])['slug'];

        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->firstOrFail();

        if ((float) $chapter->price <= 0) {
            return response()->json([
                'message' => 'Free courses can be opened without adding them to the cart.',
            ], 422);
        }

        $purchase = CoursePurchase::query()
            ->where('user_id', $user->id)
            ->where('chapter_id', $chapter->id)
            ->first();

        if ($purchase?->isCompleted()) {
            return response()->json([
                'message' => 'You already own this course.',
            ], 409);
        }

        if ($purchase?->status === CoursePurchase::STATUS_AWAITING_CONFIRMATION) {
            return response()->json([
                'message' => 'This course is already paid and waiting for confirmation.',
            ], 409);
        }

        CartItem::query()->firstOrCreate([
            'user_id' => $user->id,
            'chapter_id' => $chapter->id,
        ]);

        return response()->json([
            'message' => 'Course added to cart.',
            'cart' => $this->payload($user->id),
        ], 201);
    }

    public function destroy(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $this->assertActiveStudent($user);

        $chapter = Chapter::query()->where('slug', $slug)->firstOrFail();

        CartItem::query()
            ->where('user_id', $user->id)
            ->where('chapter_id', $chapter->id)
            ->delete();

        return response()->json([
            'message' => 'Course removed from cart.',
            'cart' => $this->payload($user->id),
        ]);
    }

    /**
     * @return array{items: list<array<string, mixed>>, count: int, amount: string}
     */
    private function payload(int $userId): array
    {
        $items = CartItem::query()
            ->where('user_id', $userId)
            ->with(['chapter' => fn ($query) => $query->with('grade:id,title')])
            ->latest('id')
            ->get()
            ->filter(fn (CartItem $item) => $item->chapter && $item->chapter->is_published)
            ->values();

        $total = $items->sum(fn (CartItem $item) => (float) $item->chapter->price);

        return [
            'items' => $items->map(fn (CartItem $item) => [
                'id' => $item->id,
                'slug' => $item->chapter->slug,
                'chapter_name' => $item->chapter->chapter_name,
                'grade_name' => $item->chapter->grade?->title,
                'thumbnail_url' => $item->chapter->thumbnail_url,
                'price' => number_format((float) $item->chapter->price, 2, '.', ''),
            ])->all(),
            'count' => $items->count(),
            'amount' => number_format($total, 2, '.', ''),
        ];
    }

    private function assertActiveStudent(mixed $user): void
    {
        if (! $user->hasRole('student')) {
            abort(response()->json([
                'message' => 'Only student accounts can use the cart.',
            ], 403));
        }

        if (($user->user_account_status ?? 'active') !== 'active') {
            abort(response()->json([
                'message' => 'Your account is blocked and cannot use the cart.',
            ], 403));
        }
    }
}
