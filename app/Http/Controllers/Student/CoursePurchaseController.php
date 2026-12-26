<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Chapter;
use App\Models\CoursePurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CoursePurchaseController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $purchases = CoursePurchase::query()
            ->where('user_id', $request->user()->id)
            ->where('status', CoursePurchase::STATUS_COMPLETED)
            ->with(['chapter' => function ($query) {
                $query->with('grade:id,title')->withCount('subChapters');
            }])
            ->latest('purchased_at')
            ->get()
            ->map(fn (CoursePurchase $purchase) => $this->listItemPayload($purchase))
            ->values();

        return response()->json($purchases);
    }

    public function status(Request $request, string $slug): JsonResponse
    {
        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with('grade:id,title')
            ->firstOrFail();

        $purchase = CoursePurchase::query()
            ->where('user_id', $request->user()->id)
            ->where('chapter_id', $chapter->id)
            ->first();

        return response()->json([
            'owned' => $purchase?->isCompleted() ?? false,
            'slug' => $chapter->slug,
            'status' => $purchase?->status,
            'purchase' => $purchase ? $this->voucherPayload($purchase, $chapter, $request->user()) : null,
        ]);
    }

    public function store(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $this->assertActiveStudent($user);

        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with('grade:id,title')
            ->firstOrFail();

        $existing = CoursePurchase::query()
            ->where('user_id', $user->id)
            ->where('chapter_id', $chapter->id)
            ->first();

        if ($existing?->isCompleted()) {
            return response()->json([
                'message' => 'You already own this course.',
                'purchase' => $this->voucherPayload($existing, $chapter, $user),
            ], 409);
        }

        if ($existing) {
            if (
                $request->filled('payment_method')
                && in_array($existing->status, [
                    CoursePurchase::STATUS_PENDING_PAYMENT,
                    CoursePurchase::STATUS_REJECTED,
                ], true)
            ) {
                $method = $request->validate([
                    'payment_method' => ['required', 'string', Rule::in(CoursePurchase::METHODS)],
                ])['payment_method'];
                $existing->update(['payment_method' => $method]);
            }

            return response()->json([
                'message' => 'Payment voucher already created.',
                'purchase' => $this->voucherPayload($existing->fresh(), $chapter, $user),
            ]);
        }

        $bank = CoursePurchase::bankSnapshot();

        if ((float) $chapter->price <= 0) {
            $purchase = CoursePurchase::query()->create([
                'user_id' => $user->id,
                'chapter_id' => $chapter->id,
                'voucher_number' => CoursePurchase::generateVoucherNumber(),
                'amount' => 0,
                ...$bank,
                'status' => CoursePurchase::STATUS_COMPLETED,
                'purchased_at' => now(),
                'confirmed_at' => now(),
            ]);

            return response()->json([
                'message' => 'Enrolled for free.',
                'purchase' => $this->voucherPayload($purchase, $chapter, $user),
            ], 201);
        }

        $method = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(CoursePurchase::METHODS)],
        ])['payment_method'];

        $purchase = CoursePurchase::query()->create([
            'user_id' => $user->id,
            'chapter_id' => $chapter->id,
            'voucher_number' => CoursePurchase::generateVoucherNumber(),
            'amount' => $chapter->price,
            'payment_method' => $method,
            ...$bank,
            'status' => CoursePurchase::STATUS_PENDING_PAYMENT,
        ]);

        return response()->json([
            'message' => 'Payment voucher created.',
            'purchase' => $this->voucherPayload($purchase, $chapter, $user),
        ], 201);
    }

    public function uploadSlip(Request $request, string $slug): JsonResponse
    {
        $user = $request->user();
        $this->assertActiveStudent($user);

        $request->validate([
            'payment_slip' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ]);

        $chapter = Chapter::query()
            ->where('is_published', true)
            ->where('slug', $slug)
            ->with('grade:id,title')
            ->firstOrFail();

        $purchase = CoursePurchase::query()
            ->where('user_id', $user->id)
            ->where('chapter_id', $chapter->id)
            ->firstOrFail();

        if ($purchase->isCompleted()) {
            return response()->json([
                'message' => 'This course is already confirmed.',
                'purchase' => $this->voucherPayload($purchase, $chapter, $user),
            ], 409);
        }

        if (! in_array($purchase->status, [
            CoursePurchase::STATUS_PENDING_PAYMENT,
            CoursePurchase::STATUS_AWAITING_CONFIRMATION,
            CoursePurchase::STATUS_REJECTED,
        ], true)) {
            return response()->json([
                'message' => 'Payment slip cannot be uploaded for this voucher.',
            ], 422);
        }

        /** @var UploadedFile $file */
        $file = $request->file('payment_slip');
        $previousSlip = $purchase->payment_slip_path;
        $path = $file->store('payment-slips', 'local');

        $purchase->update([
            'payment_slip_path' => $path,
            'slip_uploaded_at' => now(),
            'status' => CoursePurchase::STATUS_AWAITING_CONFIRMATION,
            'admin_note' => null,
        ]);

        if ($previousSlip && $previousSlip !== $path) {
            Storage::disk('local')->delete($previousSlip);
        }

        return response()->json([
            'message' => 'Payment slip uploaded. Waiting for admin confirmation.',
            'purchase' => $this->voucherPayload($purchase->fresh(), $chapter, $user),
        ]);
    }

    private function assertActiveStudent(mixed $user): void
    {
        if (! $user->hasRole('student')) {
            abort(response()->json([
                'message' => 'Only student accounts can purchase courses.',
            ], 403));
        }

        if (($user->user_account_status ?? 'active') !== 'active') {
            abort(response()->json([
                'message' => 'Your account is blocked and cannot purchase courses.',
            ], 403));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function listItemPayload(CoursePurchase $purchase): array
    {
        $chapter = $purchase->chapter;

        return [
            'id' => $purchase->id,
            'status' => $purchase->status,
            'voucher_number' => $purchase->voucher_number,
            'purchased_at' => optional($purchase->purchased_at)->toIso8601String(),
            'amount' => number_format((float) $purchase->amount, 2, '.', ''),
            'course' => $chapter ? [
                'id' => $chapter->id,
                'chapter_name' => $chapter->chapter_name,
                'slug' => $chapter->slug,
                'description' => $chapter->description,
                'thumbnail_url' => $chapter->thumbnail_url,
                'grade_name' => $chapter->grade?->title,
                'price' => number_format((float) $chapter->price, 2, '.', ''),
                'sub_chapters_count' => (int) $chapter->sub_chapters_count,
                'is_published' => (bool) $chapter->is_published,
            ] : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function voucherPayload(CoursePurchase $purchase, Chapter $chapter, mixed $user): array
    {
        return [
            'id' => $purchase->id,
            'status' => $purchase->status,
            'voucher_number' => $purchase->voucher_number,
            'amount' => number_format((float) $purchase->amount, 2, '.', ''),
            'payment_method' => $purchase->payment_method,
            'bank' => CoursePurchase::bankDetails(),
            'bank_name' => $purchase->bank_name,
            'bank_account_name' => $purchase->bank_account_name,
            'bank_account_number' => $purchase->bank_account_number,
            'bank_branch' => $purchase->bank_branch,
            'payment_slip_url' => $purchase->paymentSlipUrl(),
            'slip_uploaded_at' => optional($purchase->slip_uploaded_at)->toIso8601String(),
            'purchased_at' => optional($purchase->purchased_at)->toIso8601String(),
            'confirmed_at' => optional($purchase->confirmed_at)->toIso8601String(),
            'admin_note' => $purchase->admin_note,
            'created_at' => optional($purchase->created_at)->toIso8601String(),
            'student' => [
                'name' => $user->name,
                'email' => $user->email,
            ],
            'course' => [
                'id' => $chapter->id,
                'chapter_name' => $chapter->chapter_name,
                'slug' => $chapter->slug,
                'grade_name' => $chapter->grade?->title,
                'thumbnail_url' => $chapter->thumbnail_url,
                'price' => number_format((float) $chapter->price, 2, '.', ''),
            ],
        ];
    }
}
