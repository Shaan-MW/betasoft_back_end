<?php

use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ChapterController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GradeController;
use App\Http\Controllers\Admin\PermissionController;
use App\Http\Controllers\Admin\RoleController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentProgressController;
use App\Http\Controllers\Admin\SubChapterController;
use App\Http\Controllers\Admin\SubChapterVideoController;
use App\Http\Controllers\Admin\CourseReviewController as AdminCourseReviewController;
use App\Http\Controllers\Admin\PaymentController;
use App\Http\Controllers\PaymentSlipController;
use App\Http\Controllers\Public\CourseController;
use App\Http\Controllers\Public\CourseReviewController as PublicCourseReviewController;
use App\Http\Controllers\Student\CartController;
use App\Http\Controllers\Student\CourseLearnController;
use App\Http\Controllers\Student\CourseReviewController;
use App\Http\Controllers\Student\CoursePurchaseController;
use App\Http\Controllers\Student\OrderController;
use App\Http\Controllers\Student\VideoCommentController;
use App\Http\Controllers\Admin\VideoCommentController as AdminVideoCommentController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Public\GradeController as GradeControllerForDropdown;

Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses/filters', [CourseController::class, 'filters']);
Route::get('/courses/{slug}', [CourseController::class, 'show']);
Route::get('/reviews', [PublicCourseReviewController::class, 'index']);
Route::get('/grades', [GradeControllerForDropdown::class, 'index']);

Route::middleware(['auth:sanctum', 'active'])->get('/user', function (Request $request) {
    $user = $request->user();

    return [
        'id' => $user->id,
        'name' => $user->name,
        'email' => $user->email,
        'roles' => $user->getRoleNames(),
        'permissions' => $user->getAllPermissions()->pluck('name')->values(),
    ];
});

Route::middleware(['auth:sanctum', 'active'])->group(function () {
    Route::get('/my-courses', [CoursePurchaseController::class, 'index']);
    Route::get('/my-orders', [OrderController::class, 'index']);
    Route::get('/cart', [CartController::class, 'index']);
    Route::post('/cart', [CartController::class, 'store']);
    Route::delete('/cart/{slug}', [CartController::class, 'destroy']);
    Route::post('/cart/checkout', [OrderController::class, 'checkout']);
    Route::get('/orders/{order}', [OrderController::class, 'show']);
    Route::get('/purchases/{purchase}', [OrderController::class, 'showPurchase']);
    Route::post('/orders/{order}/payment-method', [OrderController::class, 'updateMethod']);
    Route::post('/orders/{order}/payment-slip', [OrderController::class, 'uploadSlip']);
    Route::get('/reviews/prompt', [CourseReviewController::class, 'prompt']);
    Route::post('/courses/{slug}/review', [CourseReviewController::class, 'store']);
    Route::post('/courses/{slug}/review-skip', [CourseReviewController::class, 'skip']);
    Route::get('/my-courses/{slug}/learn', [CourseLearnController::class, 'show']);
    Route::post('/my-courses/{slug}/videos/{video}/progress', [CourseLearnController::class, 'updateProgress']);
    Route::get('/my-courses/{slug}/videos/{video}/comments', [VideoCommentController::class, 'index']);
    Route::post('/my-courses/{slug}/videos/{video}/comments', [VideoCommentController::class, 'store'])
        ->middleware('throttle:10,1');
    Route::put('/my-courses/{slug}/videos/{video}/comments/{comment}', [VideoCommentController::class, 'update']);
    Route::delete('/my-courses/{slug}/videos/{video}/comments/{comment}', [VideoCommentController::class, 'destroy']);
    Route::get('/courses/{slug}/purchase-status', [CoursePurchaseController::class, 'status']);
    Route::post('/courses/{slug}/purchase', [CoursePurchaseController::class, 'store']);
    Route::post('/courses/{slug}/payment-slip', [CoursePurchaseController::class, 'uploadSlip']);
    Route::get('/payment-slips/{purchase}/{filename}', [PaymentSlipController::class, 'show'])
        ->name('payment-slips.show');

    Route::get('/admin/payments', [PaymentController::class, 'index']);
    Route::get('/admin/payments/confirmations', [PaymentController::class, 'confirmations']);
    Route::post('/admin/payments/{purchase}/confirm', [PaymentController::class, 'confirm']);
    Route::post('/admin/payments/{purchase}/reject', [PaymentController::class, 'reject']);

    Route::get('/admin/dashboard/stats', [DashboardController::class, 'stats']);
    Route::get('/admin/dashboard/view-hours', [DashboardController::class, 'viewHours']);
    Route::get('/admin/dashboard/top-courses', [DashboardController::class, 'topCourses']);
    Route::get('/admin/students', [StudentController::class, 'index']);
    Route::get('/admin/students/progress', [StudentProgressController::class, 'index']);

    Route::get('/admin/chapters', [ChapterController::class, 'index']);
    Route::post('/admin/chapters', [ChapterController::class, 'store']);
    Route::get('/admin/chapters/{chapter}', [ChapterController::class, 'show']);
    Route::post('/admin/chapters/{chapter}', [ChapterController::class, 'update']);
    Route::delete('/admin/chapters/{chapter}', [ChapterController::class, 'destroy']);

    Route::get('/admin/sub-chapters', [SubChapterController::class, 'index']);
    Route::post('/admin/sub-chapters', [SubChapterController::class, 'store']);
    Route::get('/admin/sub-chapters/{subChapter}', [SubChapterController::class, 'show']);
    Route::post('/admin/sub-chapters/{subChapter}', [SubChapterController::class, 'update']);
    Route::delete('/admin/sub-chapters/{subChapter}', [SubChapterController::class, 'destroy']);

    Route::get('/admin/sub-chapter-videos', [SubChapterVideoController::class, 'index']);
    Route::post('/admin/sub-chapter-videos', [SubChapterVideoController::class, 'store']);
    Route::get('/admin/sub-chapter-videos/{subChapterVideo}', [SubChapterVideoController::class, 'show']);
    Route::post('/admin/sub-chapter-videos/{subChapterVideo}', [SubChapterVideoController::class, 'update']);
    Route::delete('/admin/sub-chapter-videos/{subChapterVideo}', [SubChapterVideoController::class, 'destroy']);

    Route::get('/admin/reviews', [AdminCourseReviewController::class, 'index']);
    Route::post('/admin/reviews/{review}/hide', [AdminCourseReviewController::class, 'hide']);
    Route::post('/admin/reviews/{review}/unhide', [AdminCourseReviewController::class, 'unhide']);
    Route::get('/admin/video-comments', [AdminVideoCommentController::class, 'index']);
    Route::post('/admin/video-comments/{comment}/hide', [AdminVideoCommentController::class, 'hide']);
    Route::post('/admin/video-comments/{comment}/unhide', [AdminVideoCommentController::class, 'unhide']);
    Route::delete('/admin/video-comments/{comment}', [AdminVideoCommentController::class, 'destroy']);

    Route::get('/admin/grades', [GradeController::class, 'index']);
    Route::post('/admin/grades', [GradeController::class, 'store']);
    Route::get('/admin/grades/{grade}', [GradeController::class, 'show']);
    Route::put('/admin/grades/{grade}', [GradeController::class, 'update']);
    Route::delete('/admin/grades/{grade}', [GradeController::class, 'destroy']);

    Route::get('/admin/roles', [RoleController::class, 'index']);
    Route::post('/admin/roles', [RoleController::class, 'store']);
    Route::put('/admin/roles/{role}', [RoleController::class, 'update']);
    Route::delete('/admin/roles/{role}', [RoleController::class, 'destroy']);
    Route::put('/admin/roles/{role}/permissions', [RoleController::class, 'syncPermissions']);

    Route::get('/admin/users', [AdminUserController::class, 'index']);
    Route::post('/admin/users', [AdminUserController::class, 'store']);
    Route::put('/admin/users/{user}', [AdminUserController::class, 'update']);
    Route::delete('/admin/users/{user}', [AdminUserController::class, 'destroy']);

    Route::get('/admin/permissions', [PermissionController::class, 'index']);
});

