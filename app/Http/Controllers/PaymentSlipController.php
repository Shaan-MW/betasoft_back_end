<?php

namespace App\Http\Controllers;

use App\Models\CoursePurchase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentSlipController extends Controller
{
    public function show(Request $request, CoursePurchase $purchase, string $filename): StreamedResponse
    {
        $user = $request->user();

        if ((int) $purchase->user_id !== (int) $user->id && ! $user->can('payments.view')) {
            abort(403);
        }

        $path = $purchase->payment_slip_path;
        $disk = Storage::disk('local');

        if (! $path || basename($path) !== $filename || ! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, $filename, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
