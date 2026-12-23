<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_purchases', function (Blueprint $table) {
            $table->string('payment_slip_path', 500)->nullable()->after('bank_branch');
        });

        $public = Storage::disk('public');
        $private = Storage::disk('local');
        $prefix = rtrim($public->url(''), '/').'/';

        DB::table('course_purchases')
            ->whereNotNull('payment_slip_url')
            ->orderBy('id')
            ->each(function (object $purchase) use ($public, $private, $prefix) {
                $url = (string) $purchase->payment_slip_url;
                $path = null;

                if (str_starts_with($url, $prefix)) {
                    $relative = substr($url, strlen($prefix));
                } elseif (($marker = strpos($url, '/storage/')) !== false) {
                    $relative = substr($url, $marker + strlen('/storage/'));
                } else {
                    $relative = null;
                }

                if ($relative !== null && $public->exists($relative)) {
                    $private->put($relative, $public->get($relative));
                    $public->delete($relative);
                    $path = $relative;
                }

                DB::table('course_purchases')
                    ->where('id', $purchase->id)
                    ->update(['payment_slip_path' => $path]);
            });

        Schema::table('course_purchases', function (Blueprint $table) {
            $table->dropColumn('payment_slip_url');
        });
    }

    public function down(): void
    {
        Schema::table('course_purchases', function (Blueprint $table) {
            $table->string('payment_slip_url', 500)->nullable()->after('bank_branch');
        });

        $public = Storage::disk('public');
        $private = Storage::disk('local');

        DB::table('course_purchases')
            ->whereNotNull('payment_slip_path')
            ->orderBy('id')
            ->each(function (object $purchase) use ($public, $private) {
                $path = (string) $purchase->payment_slip_path;

                if (! $private->exists($path)) {
                    return;
                }

                $public->put($path, $private->get($path));
                $private->delete($path);

                DB::table('course_purchases')
                    ->where('id', $purchase->id)
                    ->update(['payment_slip_url' => $public->url($path)]);
            });

        Schema::table('course_purchases', function (Blueprint $table) {
            $table->dropColumn('payment_slip_path');
        });
    }
};
