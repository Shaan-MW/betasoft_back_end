<?php

use App\Support\SriLankanPhone;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Rewrite existing valid Sri Lankan numbers into the canonical form
     * (0771234567) and make `users.phone` unique. NULL phones stay allowed
     * for any number of users.
     *
     * Numbers that are not valid Sri Lankan mobiles are left untouched; they
     * only need fixing if the same value is shared by two accounts.
     */
    public function up(): void
    {
        $users = DB::table('users')->whereNotNull('phone')->get(['id', 'phone']);

        foreach ($users as $user) {
            $normalized = SriLankanPhone::normalize($user->phone);

            if ($normalized !== null && $normalized !== $user->phone) {
                DB::table('users')->where('id', $user->id)->update(['phone' => $normalized]);
            }
        }

        $duplicates = DB::table('users')
            ->select('phone')
            ->whereNotNull('phone')
            ->groupBy('phone')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('phone');

        if ($duplicates->isNotEmpty()) {
            throw new RuntimeException(
                'Cannot make users.phone unique; these numbers are used by more than one account: '
                .$duplicates->implode(', ').'. Edit or clear the duplicates, then run the migration again.'
            );
        }

        Schema::table('users', function (Blueprint $table) {
            $table->unique('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['phone']);
        });
    }
};
