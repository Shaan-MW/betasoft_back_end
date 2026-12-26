<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\AuthorizesAdminPermission;
use App\Http\Controllers\Controller;
use App\Models\CourseReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseReviewController extends Controller
{
    use AuthorizesAdminPermission;

    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'reviews.view');

        $reviews = CourseReview::query()
            ->with(['user:id,name,email', 'chapter:id,chapter_name,slug'])
            ->latest('id')
            ->get()
            ->map(fn (CourseReview $review) => [
                'id' => $review->id,
                'rating' => $review->rating,
                'body' => $review->body,
                'is_seed' => $review->is_seed,
                'is_hidden' => $review->is_hidden,
                'created_at' => optional($review->created_at)->toIso8601String(),
                'posted_by' => $review->user?->name ?: $review->display_name,
                'email' => $review->user?->email,
                'place' => $review->place,
                'course_name' => $review->chapter?->chapter_name,
            ]);

        return response()->json($reviews);
    }

    public function hide(Request $request, CourseReview $review): JsonResponse
    {
        $this->authorizePermission($request, 'reviews.moderate');
        $review->update(['is_hidden' => true]);

        return response()->json(['message' => 'Review hidden.']);
    }

    public function unhide(Request $request, CourseReview $review): JsonResponse
    {
        $this->authorizePermission($request, 'reviews.moderate');
        $review->update(['is_hidden' => false]);

        return response()->json(['message' => 'Review visible.']);
    }
}
