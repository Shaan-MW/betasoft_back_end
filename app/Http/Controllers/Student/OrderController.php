<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CartItem;
use App\Models\CoursePurchase;
use App\Models\Order;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class OrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->assertActiveStudent($user);

        $orders = Order::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', Order::STATUS_COMPLETED)
            ->with($this->orderCourseRelations())
            ->latest('id')
            ->get()
            ->map(fn (Order $order) => $this->orderListItem($order));

        $purchases = CoursePurchase::query()
            ->where('user_id', $user->id)
            ->whereNull('order_id')
            ->where('status', '!=', CoursePurchase::STATUS_COMPLETED)
            ->where('amount', '>', 0)
            ->with($this->purchaseCourseRelations())
            ->latest('id')
            ->get()
            ->map(fn (CoursePurchase $purchase) => $this->purchaseListItem($purchase));

        return response()->json($orders->concat($purchases)->values());
    }

    public function checkout(Request $request): JsonResponse
    {
        $user = $request->user();
        $this->assertActiveStudent($user);

        $method = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(CoursePurchase::METHODS)],
        ])['payment_method'];

        $items = CartItem::query()
            ->where('user_id', $user->id)
            ->with('chapter')
            ->get()
            ->filter(fn (CartItem $item) => $item->chapter && $item->chapter->is_published && (float) $item->chapter->price > 0)
            ->values();

        if ($items->isEmpty()) {
            return response()->json([
                'message' => 'Your cart is empty.',
            ], 422);
        }

        $order = DB::transaction(function () use ($user, $items, $method) {
            $bank = CoursePurchase::bankSnapshot();
            $amount = 0;

            $order = Order::query()->create([
                'user_id' => $user->id,
                'voucher_number' => Order::generateVoucherNumber(),
                'amount' => 0,
                'payment_method' => $method,
                ...$bank,
                'status' => Order::STATUS_PENDING_PAYMENT,
            ]);

            foreach ($items as $item) {
                $chapter = $item->chapter;
                $purchase = CoursePurchase::query()
                    ->where('user_id', $user->id)
                    ->where('chapter_id', $chapter->id)
                    ->first();

                if ($purchase?->isCompleted() || $purchase?->status === CoursePurchase::STATUS_AWAITING_CONFIRMATION) {
                    continue;
                }

                $price = (float) $chapter->price;
                $amount += $price;

                if ($purchase) {
                    $purchase->update([
                        'order_id' => $order->id,
                        'amount' => $price,
                        'payment_method' => $method,
                        ...$bank,
                        'status' => CoursePurchase::STATUS_PENDING_PAYMENT,
                        'admin_note' => null,
                    ]);
                } else {
                    CoursePurchase::query()->create([
                        'user_id' => $user->id,
                        'chapter_id' => $chapter->id,
                        'order_id' => $order->id,
                        'voucher_number' => CoursePurchase::generateVoucherNumber(),
                        'amount' => $price,
                        'payment_method' => $method,
                        ...$bank,
                        'status' => CoursePurchase::STATUS_PENDING_PAYMENT,
                    ]);
                }
            }

            if ($amount <= 0) {
                $order->delete();

                return null;
            }

            $order->update(['amount' => $amount]);
            CartItem::query()->where('user_id', $user->id)->delete();

            return $order->fresh($this->orderCourseRelations());
        });

        if (! $order) {
            return response()->json([
                'message' => 'Those courses are already paid or waiting for confirmation.',
            ], 409);
        }

        return response()->json([
            'message' => 'Order created.',
            'order' => $this->orderPayload($order),
        ], 201);
    }

    public function show(Request $request, Order $order): JsonResponse
    {
        $this->assertOwner($request, $order);

        return response()->json($this->orderPayload($order->load($this->orderCourseRelations())));
    }

    public function showPurchase(Request $request, CoursePurchase $purchase): JsonResponse
    {
        $this->assertActiveStudent($request->user());

        if ((int) $purchase->user_id !== (int) $request->user()->id || $purchase->order_id) {
            abort(404);
        }

        return response()->json($this->purchasePayload($purchase->load($this->purchaseCourseRelations())));
    }

    public function updateMethod(Request $request, Order $order): JsonResponse
    {
        $this->assertOwner($request, $order);

        if (! in_array($order->status, [Order::STATUS_PENDING_PAYMENT, Order::STATUS_REJECTED], true)) {
            return response()->json([
                'message' => 'The payment method cannot be changed for this order.',
            ], 422);
        }

        $method = $request->validate([
            'payment_method' => ['required', 'string', Rule::in(CoursePurchase::METHODS)],
        ])['payment_method'];

        $order->update(['payment_method' => $method]);
        $order->purchases()->update(['payment_method' => $method]);

        return response()->json([
            'message' => 'Payment method updated.',
            'order' => $this->orderPayload($order->fresh($this->orderCourseRelations())),
        ]);
    }

    public function uploadSlip(Request $request, Order $order): JsonResponse
    {
        $this->assertOwner($request, $order);

        $request->validate([
            'payment_slip' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:2048'],
        ]);

        if ($order->status === Order::STATUS_COMPLETED) {
            return response()->json([
                'message' => 'This order is already confirmed.',
            ], 409);
        }

        if (! in_array($order->status, [
            Order::STATUS_PENDING_PAYMENT,
            Order::STATUS_AWAITING_CONFIRMATION,
            Order::STATUS_REJECTED,
        ], true)) {
            return response()->json([
                'message' => 'Payment slip cannot be uploaded for this order.',
            ], 422);
        }

        if (! $order->payment_method) {
            return response()->json([
                'message' => 'Choose a payment method before uploading the receipt.',
            ], 422);
        }

        /** @var UploadedFile $file */
        $file = $request->file('payment_slip');
        $previousSlip = $order->payment_slip_path;
        $path = $file->store('payment-slips', 'local');

        $order->update([
            'payment_slip_path' => $path,
            'slip_uploaded_at' => now(),
            'status' => Order::STATUS_AWAITING_CONFIRMATION,
            'admin_note' => null,
        ]);

        $order->purchases()->update([
            'payment_slip_path' => $path,
            'slip_uploaded_at' => now(),
            'status' => CoursePurchase::STATUS_AWAITING_CONFIRMATION,
            'payment_method' => $order->payment_method,
            'admin_note' => null,
        ]);

        if ($previousSlip && $previousSlip !== $path) {
            Storage::disk('local')->delete($previousSlip);
        }

        return response()->json([
            'message' => 'Payment slip uploaded. Waiting for admin confirmation.',
            'order' => $this->orderPayload($order->fresh($this->orderCourseRelations())),
        ]);
    }

    private function assertOwner(Request $request, Order $order): void
    {
        $this->assertActiveStudent($request->user());

        if ((int) $order->user_id !== (int) $request->user()->id) {
            abort(403);
        }
    }

    private function assertActiveStudent(mixed $user): void
    {
        if (! $user->hasRole('student')) {
            abort(response()->json([
                'message' => 'Only student accounts can place orders.',
            ], 403));
        }

        if (($user->user_account_status ?? 'active') !== 'active') {
            abort(response()->json([
                'message' => 'Your account is blocked and cannot place orders.',
            ], 403));
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function orderListItem(Order $order): array
    {
        return [
            'id' => $order->id,
            'kind' => 'order',
            'status' => $order->status,
            'voucher_number' => $order->voucher_number,
            'amount' => number_format((float) $order->amount, 2, '.', ''),
            'payment_method' => $order->payment_method,
            'payment_slip_url' => $order->paymentSlipUrl(),
            'admin_note' => $order->admin_note,
            'created_at' => optional($order->created_at)->toIso8601String(),
            'continue_path' => '/my-orders/'.$order->id,
            'courses' => $order->purchases->map(fn (CoursePurchase $purchase) => $this->courseItem($purchase))->values(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function purchaseListItem(CoursePurchase $purchase): array
    {
        $slug = $purchase->chapter?->slug;

        return [
            'id' => $purchase->id,
            'kind' => 'purchase',
            'status' => $purchase->status,
            'voucher_number' => $purchase->voucher_number,
            'amount' => number_format((float) $purchase->amount, 2, '.', ''),
            'payment_method' => $purchase->payment_method,
            'payment_slip_url' => $purchase->paymentSlipUrl(),
            'admin_note' => $purchase->admin_note,
            'created_at' => optional($purchase->created_at)->toIso8601String(),
            'continue_path' => $purchase->status === CoursePurchase::STATUS_AWAITING_CONFIRMATION
                ? '/my-orders/purchase/'.$purchase->id
                : ($slug ? '/courses/'.$slug.'/buy' : '/my-orders'),
            'courses' => [$this->courseItem($purchase)],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function purchasePayload(CoursePurchase $purchase): array
    {
        return [
            ...$this->purchaseListItem($purchase),
            'bank' => CoursePurchase::bankDetails(),
            'slip_uploaded_at' => optional($purchase->slip_uploaded_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function orderCourseRelations(): array
    {
        return [
            'purchases.chapter' => fn ($query) => $query->withCount('subChapters'),
            'purchases.chapter.grade:id,title',
            'purchases.chapter.subChapters' => fn ($query) => $query->withCount('videos'),
        ];
    }

    /**
     * @return array<int|string, mixed>
     */
    private function purchaseCourseRelations(): array
    {
        return [
            'chapter' => fn ($query) => $query->withCount('subChapters'),
            'chapter.grade:id,title',
            'chapter.subChapters' => fn ($query) => $query->withCount('videos'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function orderPayload(Order $order): array
    {
        return [
            ...$this->orderListItem($order),
            'bank' => CoursePurchase::bankDetails(),
            'slip_uploaded_at' => optional($order->slip_uploaded_at)->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function courseItem(CoursePurchase $purchase): array
    {
        $chapter = $purchase->chapter;

        return [
            'purchase_id' => $purchase->id,
            'slug' => $chapter?->slug,
            'chapter_name' => $chapter?->chapter_name,
            'description' => $chapter?->description,
            'grade_name' => $chapter?->grade?->title,
            'medium' => $chapter?->medium,
            'thumbnail_url' => $chapter?->thumbnail_url,
            'price' => $chapter ? number_format((float) $chapter->price, 2, '.', '') : null,
            'sub_chapters_count' => (int) ($chapter?->sub_chapters_count ?? 0),
            'amount' => number_format((float) $purchase->amount, 2, '.', ''),
            'lessons' => $chapter
                ? $chapter->subChapters->map(fn ($lesson) => [
                    'id' => $lesson->id,
                    'title' => $lesson->title,
                    'description' => $lesson->description,
                    'videos_count' => (int) ($lesson->videos_count ?? 0),
                ])->values()->all()
                : [],
        ];
    }
}
