<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'chapter_id']);
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('voucher_number', 40)->unique();
            $table->decimal('amount', 10, 2);
            $table->string('payment_method', 16)->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->string('bank_account_name', 160)->nullable();
            $table->string('bank_account_number', 80)->nullable();
            $table->string('bank_branch', 120)->nullable();
            $table->string('payment_slip_path', 500)->nullable();
            $table->timestamp('slip_uploaded_at')->nullable();
            $table->string('status', 32)->default('pending_payment');
            $table->timestamp('purchased_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('admin_note')->nullable();
            $table->timestamps();
        });

        Schema::table('course_purchases', function (Blueprint $table) {
            $table->foreignId('order_id')->nullable()->after('chapter_id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('course_purchases', function (Blueprint $table) {
            $table->dropConstrainedForeignId('order_id');
        });

        Schema::dropIfExists('orders');
        Schema::dropIfExists('cart_items');
    }
};
