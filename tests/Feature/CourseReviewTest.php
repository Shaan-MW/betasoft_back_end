<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\CourseReview;
use App\Models\Grade;
use App\Models\SubChapter;
use App\Models\SubChapterVideo;
use App\Models\User;
use App\Models\VideoProgress;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Lottery;
use Tests\TestCase;

class CourseReviewTest extends TestCase
{
    use RefreshDatabase;

    private Chapter $chapter;

    private SubChapterVideo $video;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $grade = Grade::query()->create(['title' => 'Grade 12', 'slug' => 'grade-12']);
        $this->chapter = Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => 'Python',
            'slug' => 'python',
            'price' => 2000,
            'is_published' => true,
        ]);
        $lesson = SubChapter::query()->forceCreate([
            'chapter_id' => $this->chapter->id,
            'title' => 'Lesson 1',
            'sort_order' => 1,
        ]);
        $this->video = SubChapterVideo::query()->forceCreate([
            'sub_chapter_id' => $lesson->id,
            'title' => 'Intro',
            'video_path' => 'videos/intro.mp4',
            'duration_seconds' => 60,
            'sort_order' => 1,
        ]);
    }

    public function test_home_reviews_use_ict_seed_reviews_until_a_student_posts(): void
    {
        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonCount(3)
            ->assertJsonPath('0.quote', 'The A/L ICT lessons made programming and databases much clearer.')
            ->assertJsonPath('0.name', 'Nimali');

        $student = $this->studentWhoFinished();

        $this->actingAs($student)->postJson('/api/courses/python/review', [
            'rating' => 5,
            'body' => 'The Python lessons made loops and lists easy to follow.',
        ])->assertCreated();

        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.name', 'Review Student')
            ->assertJsonPath('0.rating', 5)
            ->assertJsonPath('0.course_name', 'Python');
    }

    public function test_student_must_finish_the_course_before_reviewing(): void
    {
        $student = $this->student();
        $this->ownCourse($student);

        $this->actingAs($student)->postJson('/api/courses/python/review', [
            'rating' => 4,
            'body' => 'The lessons were clear and practical.',
        ])->assertStatus(422);

        $this->finishCourse($student);

        Lottery::alwaysWin();

        $this->actingAs($student)
            ->getJson('/api/reviews/prompt?reason=complete&slug=python')
            ->assertOk()
            ->assertJsonPath('prompt.slug', 'python');

        $this->actingAs($student)->postJson('/api/courses/python/review-skip')->assertOk();

        $this->actingAs($student)
            ->getJson('/api/reviews/prompt?reason=login')
            ->assertOk()
            ->assertJsonPath('prompt', null);
    }

    public function test_admin_can_see_who_posted_a_review(): void
    {
        $student = $this->studentWhoFinished();

        $this->actingAs($student)->postJson('/api/courses/python/review', [
            'rating' => 4,
            'body' => 'The ICT practice helped me revise before the exam.',
        ])->assertCreated();

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)
            ->getJson('/api/admin/reviews')
            ->assertOk()
            ->assertJsonFragment([
                'posted_by' => 'Review Student',
                'email' => $student->email,
                'course_name' => 'Python',
            ]);

        $reviewId = CourseReview::query()->where('user_id', $student->id)->value('id');

        $this->actingAs($admin)->postJson('/api/admin/reviews/'.$reviewId.'/hide')->assertOk();

        $this->getJson('/api/reviews')
            ->assertOk()
            ->assertJsonPath('0.is_seed', true);
    }

    private function studentWhoFinished(): User
    {
        $student = $this->student();
        $this->ownCourse($student);
        $this->finishCourse($student);

        return $student;
    }

    private function student(): User
    {
        $user = User::factory()->create([
            'name' => 'Review Student',
        ]);
        $user->forceFill(['user_account_status' => 'active'])->save();
        $user->assignRole('student');

        return $user;
    }

    private function ownCourse(User $student): void
    {
        CoursePurchase::query()->create([
            'user_id' => $student->id,
            'chapter_id' => $this->chapter->id,
            'voucher_number' => 'BLMS-REVIEW-1',
            'amount' => 2000,
            'status' => CoursePurchase::STATUS_COMPLETED,
            'purchased_at' => now(),
            'confirmed_at' => now(),
        ]);
    }

    private function finishCourse(User $student): void
    {
        VideoProgress::query()->create([
            'user_id' => $student->id,
            'sub_chapter_video_id' => $this->video->id,
            'watched_seconds' => 60,
            'is_completed' => true,
            'completed_at' => now(),
            'last_watched_at' => now(),
        ]);
    }
}
