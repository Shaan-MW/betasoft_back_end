<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('course_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('chapter_id')->nullable()->constrained()->nullOnDelete();
            $table->string('display_name');
            $table->string('place')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('body');
            $table->boolean('is_seed')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'chapter_id']);
            $table->index(['is_hidden', 'is_seed', 'created_at']);
        });

        Schema::create('course_review_prompts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chapter_id')->constrained()->cascadeOnDelete();
            $table->timestamp('skipped_at')->nullable();
            $table->timestamp('last_prompted_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'chapter_id']);
        });

        $now = now();

        DB::table('course_reviews')->insert([
            [
                'user_id' => null,
                'chapter_id' => null,
                'display_name' => 'Nimali',
                'place' => 'Kandy',
                'rating' => 5,
                'body' => 'The A/L ICT lessons made programming and databases much clearer.',
                'is_seed' => true,
                'is_hidden' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => null,
                'chapter_id' => null,
                'display_name' => 'Ruwan',
                'place' => 'Galle',
                'rating' => 5,
                'body' => 'I could follow the Python course in my own medium and practise at home.',
                'is_seed' => true,
                'is_hidden' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'user_id' => null,
                'chapter_id' => null,
                'display_name' => 'Arun',
                'place' => 'Jaffna',
                'rating' => 4,
                'body' => 'The networking lessons helped me understand how computers actually work.',
                'is_seed' => true,
                'is_hidden' => false,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('course_review_prompts');
        Schema::dropIfExists('course_reviews');
    }
};
