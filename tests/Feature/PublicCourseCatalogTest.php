<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Grade;
use App\Models\SubChapter;
use App\Models\SubChapterVideo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCourseCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_courses_can_be_filtered_by_grade_medium_and_search(): void
    {
        $g10 = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        $g11 = Grade::query()->create(['title' => 'Grade 11', 'slug' => 'grade-11']);
        $this->chapter($g10, 'Python Basics', 'sinhala');
        $this->chapter($g10, 'Networking', 'tamil');
        $this->chapter($g11, 'Python Advanced', 'english');

        $this->getJson('/api/courses?grade_id='.$g10->id)->assertOk()->assertJsonCount(2);
        $this->getJson('/api/courses?medium=tamil')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.chapter_name', 'Networking')
            ->assertJsonPath('0.medium', 'tamil')
            ->assertJsonPath('0.sub_chapters_count', 0)
            ->assertJsonPath('0.videos_count', 0);
        $this->getJson('/api/courses?q=python')->assertOk()->assertJsonCount(2);
        $this->getJson('/api/courses?q=python&grade_id='.$g11->id.'&medium=english')
            ->assertOk()
            ->assertJsonCount(1);
        $this->getJson('/api/courses?medium=french')->assertOk()->assertJsonCount(3);

        $this->getJson('/api/courses/filters')
            ->assertOk()
            ->assertJsonCount(2, 'grades')
            ->assertJsonPath('mediums', ['sinhala', 'tamil', 'english']);
    }

    public function test_course_detail_only_exposes_free_preview_video_links(): void
    {
        $grade = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        $chapter = $this->chapter($grade, 'Algebra', 'sinhala');
        $lesson = SubChapter::query()->forceCreate(['chapter_id' => $chapter->id, 'title' => 'L1', 'sort_order' => 1]);
        SubChapterVideo::query()->forceCreate([
            'sub_chapter_id' => $lesson->id, 'title' => 'Free', 'video_path' => 'https://youtu.be/free123456',
            'is_free_preview' => true, 'sort_order' => 1,
        ]);
        SubChapterVideo::query()->forceCreate([
            'sub_chapter_id' => $lesson->id, 'title' => 'Paid', 'video_path' => 'https://youtu.be/paid123456',
            'is_free_preview' => false, 'sort_order' => 2,
        ]);

        $this->getJson('/api/courses/'.$chapter->slug)
            ->assertOk()
            ->assertJsonPath('sub_chapters.0.videos.0.video_path', 'https://youtu.be/free123456')
            ->assertJsonPath('sub_chapters.0.videos.1.is_free_preview', false)
            ->assertJsonPath('sub_chapters.0.videos.1.video_path', null);
    }

    private function chapter(Grade $grade, string $name, string $medium): Chapter
    {
        return Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'medium' => $medium,
            'chapter_name' => $name,
            'slug' => str($name)->slug('_')->toString(),
            'video_url' => 'https://youtu.be/preview1234',
            'price' => 1000,
            'is_published' => true,
        ]);
    }
}
