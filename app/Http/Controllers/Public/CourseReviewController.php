<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\CourseReview;
use Illuminate\Http\JsonResponse;

class CourseReviewController extends Controller
{
    public function index(): JsonResponse
    {
        $reviews = CourseReview::query()
            ->where('is_hidden', false)
            ->where('is_seed', false)
            ->with(['user:id,name', 'chapter:id,chapter_name'])
            ->latest('id')
            ->limit(3)
            ->get();

        if ($reviews->isEmpty()) {
            $reviews = CourseReview::query()
                ->where('is_hidden', false)
                ->where('is_seed', true)
                ->orderBy('id')
                ->limit(3)
                ->get();
        }

        return response()->json($reviews->map(fn (CourseReview $review) => [
            'id' => $review->id,
            'quote' => $review->body,
            'name' => $review->user?->name ?: $review->display_name,
            'place' => $review->place,
            'rating' => $review->rating,
            'course_name' => $review->chapter?->chapter_name,
            'is_seed' => $review->is_seed,
        ])->values());
    }
}
