<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\Grade;
use App\Models\SubChapter;
use App\Models\SubChapterVideo;
use App\Models\User;
use App\Models\VideoComment;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoCommentTest extends TestCase
{
    use RefreshDatabase;

    private Chapter $chapter;

    private SubChapterVideo $video;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);

        $grade = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        $this->chapter = Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => 'Algebra',
            'slug' => 'algebra',
            'price' => 1500,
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
            'video_path' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            'sort_order' => 1,
        ]);
    }

    public function test_owner_can_post_and_reply(): void
    {
        $owner = $this->owner();

        $question = $this->actingAs($owner)
            ->postJson($this->url(), ['body' => 'How does this work?'])
            ->assertCreated()
            ->assertJsonPath('is_mine', true)
            ->assertJsonPath('is_teacher', false);

        $this->actingAs($owner)
            ->postJson($this->url(), ['body' => 'Never mind', 'parent_id' => $question->json('id')])
            ->assertCreated()
            ->assertJsonPath('parent_id', $question->json('id'));

        $this->actingAs($owner)
            ->getJson($this->url())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonCount(1, 'data.0.replies')
            ->assertJsonPath('data.0.body', 'How does this work?');
    }

    public function test_non_owner_is_forbidden(): void
    {
        $stranger = $this->student();

        $this->actingAs($stranger)->getJson($this->url())->assertForbidden();
        $this->actingAs($stranger)->postJson($this->url(), ['body' => 'Hi'])->assertForbidden();
    }

    public function test_reply_to_a_reply_attaches_to_the_question(): void
    {
        $owner = $this->owner();
        $questionId = $this->actingAs($owner)->postJson($this->url(), ['body' => 'Q'])->json('id');
        $replyId = $this->actingAs($owner)
            ->postJson($this->url(), ['body' => 'R1', 'parent_id' => $questionId])
            ->json('id');

        $this->actingAs($owner)
            ->postJson($this->url(), ['body' => 'R2', 'parent_id' => $replyId])
            ->assertCreated()
            ->assertJsonPath('parent_id', $questionId);
    }

    public function test_only_author_can_edit_or_delete(): void
    {
        $author = $this->owner();
        $other = $this->owner();
        $id = $this->actingAs($author)->postJson($this->url(), ['body' => 'Original'])->json('id');

        $this->actingAs($other)->putJson($this->url($id), ['body' => 'Hacked'])->assertForbidden();
        $this->actingAs($other)->deleteJson($this->url($id))->assertForbidden();

        $this->actingAs($author)
            ->putJson($this->url($id), ['body' => 'Updated'])
            ->assertOk()
            ->assertJsonPath('body', 'Updated');
        $this->assertNotNull(VideoComment::query()->find($id)->edited_at);

        $this->actingAs($author)->deleteJson($this->url($id))->assertNoContent();
        $this->assertDatabaseMissing('video_comments', ['id' => $id]);
    }

    public function test_hidden_comments_are_not_listed_for_students(): void
    {
        $owner = $this->owner();
        $id = $this->actingAs($owner)->postJson($this->url(), ['body' => 'Spam'])->json('id');
        VideoComment::query()->whereKey($id)->update(['is_hidden' => true]);

        $this->actingAs($owner)->getJson($this->url())->assertOk()->assertJsonCount(0, 'data');
        $this->actingAs($this->admin())->getJson($this->url())->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_admin_can_reply_as_teacher_hide_and_delete(): void
    {
        $owner = $this->owner();
        $admin = $this->admin();
        $id = $this->actingAs($owner)->postJson($this->url(), ['body' => 'Question'])->json('id');

        $this->actingAs($admin)
            ->postJson($this->url(), ['body' => 'Answer', 'parent_id' => $id])
            ->assertCreated()
            ->assertJsonPath('is_teacher', true);

        $this->actingAs($admin)->getJson('/api/admin/video-comments')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.course.slug', 'algebra');

        $this->actingAs($admin)->postJson("/api/admin/video-comments/{$id}/hide")->assertOk();
        $this->assertTrue(VideoComment::query()->find($id)->is_hidden);

        $this->actingAs($admin)->postJson("/api/admin/video-comments/{$id}/unhide")->assertOk();
        $this->assertFalse(VideoComment::query()->find($id)->is_hidden);

        $this->actingAs($owner)->postJson("/api/admin/video-comments/{$id}/hide")->assertForbidden();

        $this->actingAs($admin)->deleteJson("/api/admin/video-comments/{$id}")->assertNoContent();
        $this->assertDatabaseCount('video_comments', 0);
    }

    private function url(?int $commentId = null): string
    {
        $base = "/api/my-courses/algebra/videos/{$this->video->id}/comments";

        return $commentId === null ? $base : "{$base}/{$commentId}";
    }

    private function owner(): User
    {
        $user = $this->student();
        CoursePurchase::query()->forceCreate([
            'user_id' => $user->id,
            'chapter_id' => $this->chapter->id,
            'status' => CoursePurchase::STATUS_COMPLETED,
            'amount' => 1500,
        ]);

        return $user;
    }

    private function student(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['user_account_status' => 'active'])->save();
        $user->assignRole('student');

        return $user;
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['user_account_status' => 'active'])->save();
        $admin->assignRole('admin');

        return $admin;
    }
}
