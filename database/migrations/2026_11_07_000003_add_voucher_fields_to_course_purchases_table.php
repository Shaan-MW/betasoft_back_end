<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('course_purchases', function (Blueprint $table) {
            $table->string('voucher_number', 40)->nullable()->unique()->after('chapter_id');
            $table->string('bank_name', 120)->nullable()->after('amount');
            $table->string('bank_account_name', 160)->nullable()->after('bank_name');
            $table->string('bank_account_number', 80)->nullable()->after('bank_account_name');
            $table->string('bank_branch', 120)->nullable()->after('bank_account_number');
            $table->string('payment_slip_url', 500)->nullable()->after('bank_branch');
            $table->timestamp('slip_uploaded_at')->nullable()->after('payment_slip_url');
            $table->timestamp('confirmed_at')->nullable()->after('purchased_at');
            $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            $table->text('admin_note')->nullable()->after('confirmed_by');
        });
    }

    public function down(): void
    {
        Schema::table('course_purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('confirmed_by');
            $table->dropColumn([
                'voucher_number',
                'bank_name',
                'bank_account_name',
                'bank_account_number',
                'bank_branch',
                'payment_slip_url',
                'slip_uploaded_at',
                'confirmed_at',
                'admin_note',
            ]);
        });
    }
};
