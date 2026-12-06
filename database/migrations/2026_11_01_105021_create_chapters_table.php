<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('chapters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('grade_id')->constrained()->cascadeOnDelete();
            $table->string('chapter_name', 200);
            $table->string('slug', 220);
            $table->text('description')->nullable();
            $table->string('thumbnail_url', 500)->nullable();
            $table->string('preview_url', 500)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->decimal('price', 10, 2);
            $table->boolean('is_published')->default(false);
            $table->timestamps();

            $table->unique(['grade_id', 'slug']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('chapters');
    }
};
