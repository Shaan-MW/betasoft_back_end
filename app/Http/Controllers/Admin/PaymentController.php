<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CoursePurchase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PaymentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'payments.view');

        $purchases = CoursePurchase::query()
            ->with([
                'user:id,name,email',
                'chapter:id,chapter_name,slug,grade_id',
                'chapter.grade:id,title',
                'confirmer:id,name',
                'order',
            ])
            ->latest('id')
            ->get()
            ->map(fn (CoursePurchase $purchase) => $this->payload($purchase))
            ->values();

        return response()->json($purchases);
    }

    public function confirmations(Request $request): JsonResponse
    {
        $this->authorizePermission($request, 'payments.view');

        $purchases = CoursePurchase::query()
            ->where('status', CoursePurchase::STATUS_AWAITING_CONFIRMATION)
            ->with([
                'user:id,name,email',
                'chapter:id,chapter_name,slug,grade_id',
                'chapter.grade:id,title',
                'order',
            ])
            ->latest('slip_uploaded_at')
            ->get()
            ->map(fn (CoursePurchase $purchase) => $this->payload($purchase))
            ->values();

        return response()->json($purchases);
    }

    public function confirm(Request $request, CoursePurchase $purchase): JsonResponse
    {
        $this->authorizePermission($request, 'payments.confirm');

        if ($purchase->status !== CoursePurchase::STATUS_AWAITING_CONFIRMATION) {
            return response()->json([
                'message' => 'Only payments awaiting confirmation can be confirmed.',
            ], 422);
        }

        if (! $purchase->payment_slip_path) {
            return response()->json([
                'message' => 'Payment slip is missing.',
            ], 422);
        }

        $this->purchasesForPayment($purchase)->each(function (CoursePurchase $row) use ($request) {
            $row->update([
                'status' => CoursePurchase::STATUS_COMPLETED,
                'purchased_at' => $row->purchased_at ?? now(),
                'confirmed_at' => now(),
                'confirmed_by' => $request->user()->id,
                'admin_note' => null,
            ]);
        });

        if ($purchase->order_id) {
            $purchase->order?->update([
                'status' => CoursePurchase::STATUS_COMPLETED,
                'purchased_at' => $purchase->order->purchased_at ?? now(),
                'confirmed_at' => now(),
                'confirmed_by' => $request->user()->id,
                'admin_note' => null,
            ]);
        }

        return response()->json($this->payload($purchase->fresh()->load([
            'user:id,name,email',
            'chapter:id,chapter_name,slug,grade_id',
            'chapter.grade:id,title',
            'confirmer:id,name',
            'order',
        ])));
    }

    public function reject(Request $request, CoursePurchase $purchase): JsonResponse
    {
        $this->authorizePermission($request, 'payments.confirm');

        $data = $request->validate([
            'admin_note' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($purchase->status !== CoursePurchase::STATUS_AWAITING_CONFIRMATION) {
            return response()->json([
                'message' => 'Only payments awaiting confirmation can be rejected.',
            ], 422);
        }

        $note = $data['admin_note'] ?? 'Payment slip rejected. Please upload a clear slip.';

        $this->purchasesForPayment($purchase)->each(function (CoursePurchase $row) use ($note) {
            $row->update([
                'status' => CoursePurchase::STATUS_REJECTED,
                'admin_note' => $note,
                'confirmed_at' => null,
                'confirmed_by' => null,
            ]);
        });

        if ($purchase->order_id) {
            $purchase->order?->update([
                'status' => CoursePurchase::STATUS_REJECTED,
                'admin_note' => $note,
                'confirmed_at' => null,
                'confirmed_by' => null,
            ]);
        }

        return response()->json($this->payload($purchase->fresh()->load([
            'user:id,name,email',
            'chapter:id,chapter_name,slug,grade_id',
            'chapter.grade:id,title',
            'confirmer:id,name',
            'order',
        ])));
    }

    private function authorizePermission(Request $request, string $permission): void
    {
        if (! $request->user()?->can($permission)) {
            abort(response()->json(['message' => 'Forbidden.'], 403));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(CoursePurchase $purchase): array
    {
        return [
            'id' => $purchase->id,
            'voucher_number' => $purchase->voucher_number,
            'status' => $purchase->status,
            'amount' => number_format((float) $purchase->amount, 2, '.', ''),
            'payment_method' => $purchase->payment_method,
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
            'student' => $purchase->user ? [
                'id' => $purchase->user->id,
                'name' => $purchase->user->name,
                'email' => $purchase->user->email,
            ] : null,
            'course' => $purchase->chapter ? [
                'id' => $purchase->chapter->id,
                'chapter_name' => $purchase->chapter->chapter_name,
                'slug' => $purchase->chapter->slug,
                'grade_name' => $purchase->chapter->grade?->title,
            ] : null,
            'confirmed_by' => $purchase->confirmer ? [
                'id' => $purchase->confirmer->id,
                'name' => $purchase->confirmer->name,
            ] : null,
            'order_id' => $purchase->order_id,
            'order_voucher' => $purchase->order?->voucher_number,
            'order_amount' => $purchase->order
                ? number_format((float) $purchase->order->amount, 2, '.', '')
                : null,
        ];
    }

    /**
     * @return \Illuminate\Support\Collection<int, CoursePurchase>
     */
    private function purchasesForPayment(CoursePurchase $purchase)
    {
        if (! $purchase->order_id) {
            return collect([$purchase]);
        }

        return CoursePurchase::query()
            ->where('order_id', $purchase->order_id)
            ->get();
    }
}
