<?php

namespace Database\Seeders;

use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\Grade;
use App\Models\SubChapter;
use App\Models\SubChapterVideo;
use App\Models\User;
use App\Models\VideoProgress;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class ShowcaseDemoSeeder extends Seeder
{
    private const DEMO_CHAPTER_PREFIX = 'demo-';

    private const DEMO_STUDENT_DOMAIN = 'demo.betasoft.lk';

    private const STUDENT_PASSWORD = 'Student@123';

    /**
     * Public educational YouTube IDs used for demo lesson embeds.
     *
     * @var list<string>
     */
    private array $youtubeIds = [
        'rfscVS0vtbw',
        'PkZNo7MFNFg',
        '8jLOx1hD3_o',
        'kqtD5dpn9C8',
        'HXV3zeQKqGY',
        'ZSPZob_1TOk',
        'Ke90Tje7VS0',
        'W6NZfCO5SIk',
        'pQN-pnXSmQw',
        'OK_JCtrrv-c',
        '3PC-Pp6_FOw',
        'RBSGKlAvoiM',
        'SqcY0GlETPk',
        'FXpIoQ17XFM',
        'Tn6-PIqc4UM',
        'bMknfKXIFA8',
        'zOjov-2OZ0E',
        '1Rs2ND1ryYc',
        '0-S5a0eXPoc',
        'eIrMbAQSU34',
    ];

    /**
     * @var list<string>
     */
    private array $firstNames = [
        'Ayesha', 'Kasun', 'Nimali', 'Dilshan', 'Ishara', 'Tharindu', 'Sajani', 'Ruwan',
        'Menaka', 'Chamath', 'Nadeesha', 'Isuru', 'Sanduni', 'Pasindu', 'Hiruni', 'Lakmal',
        'Nethmi', 'Gayan', 'Sewwandi', 'Danushka',
    ];

    /**
     * @var list<string>
     */
    private array $lastNames = [
        'Perera', 'Fernando', 'Silva', 'Jayasinghe', 'Bandara', 'Gunasekara', 'Wickramasinghe',
        'Rathnayake', 'Dissanayake', 'Karunaratne',
    ];

    /**
     * @var list<string>
     */
    private array $chapterTopics = [
        'Introduction to Computing',
        'Programming Foundations',
        'Data Representation',
        'Computer Systems',
        'Networking Basics',
        'Databases',
        'Web Technologies',
        'Algorithms & Logic',
        'Cybersecurity Essentials',
        'Software Development',
        'ICT for Business',
        'Digital Citizenship',
    ];

    /**
     * @var list<string>
     */
    private array $subChapterTopics = [
        'Getting Started',
        'Core Concepts',
        'Worked Examples',
        'Practice Lab',
        'Exam Focus',
        'Common Mistakes',
        'Revision Drill',
        'Challenge Set',
        'Project Walkthrough',
        'Summary & Quiz Prep',
    ];

    /**
     * @var list<string>
     */
    private array $videoTitles = [
        'Lesson Overview',
        'Key Definitions',
        'Step-by-step Demo',
        'Guided Practice',
        'Problem Solving',
        'Past Paper Tips',
        'Quick Recap',
        'Hands-on Activity',
        'Deep Dive',
        'Checkpoint Review',
    ];

    public function run(): void
    {
        $this->command?->info('Seeding showcase demo data...');

        Role::findOrCreate('student', 'web');
        Role::findOrCreate('admin', 'web');

        DB::transaction(function () {
            $this->cleanupPreviousDemo();

            $grades = $this->seedGrades();
            $admin = User::query()->role('admin')->first();
            $students = $this->seedStudents();
            $chapters = $this->seedCurriculum($grades);
            $this->seedPurchasesAndProgress($students, $chapters, $admin);
        });

        $this->command?->info('Showcase demo seed complete.');
        $this->command?->info('Demo students: student01@demo.betasoft.lk … student20@demo.betasoft.lk');
        $this->command?->info('Password for all demo students: '.self::STUDENT_PASSWORD);
    }

    private function cleanupPreviousDemo(): void
    {
        $demoChapterIds = Chapter::query()
            ->where('slug', 'like', self::DEMO_CHAPTER_PREFIX.'%')
            ->pluck('id');

        if ($demoChapterIds->isNotEmpty()) {
            $subChapterIds = SubChapter::query()
                ->whereIn('chapter_id', $demoChapterIds)
                ->pluck('id');

            $videoIds = SubChapterVideo::query()
                ->whereIn('sub_chapter_id', $subChapterIds)
                ->pluck('id');

            if ($videoIds->isNotEmpty()) {
                VideoProgress::query()->whereIn('sub_chapter_video_id', $videoIds)->delete();
            }

            CoursePurchase::query()->whereIn('chapter_id', $demoChapterIds)->delete();

            if ($subChapterIds->isNotEmpty()) {
                SubChapterVideo::query()->whereIn('sub_chapter_id', $subChapterIds)->delete();
                SubChapter::query()->whereIn('id', $subChapterIds)->delete();
            }

            Chapter::query()->whereIn('id', $demoChapterIds)->delete();
        }

        $demoStudents = User::query()
            ->where('email', 'like', '%@'.self::DEMO_STUDENT_DOMAIN)
            ->get();

        foreach ($demoStudents as $student) {
            VideoProgress::query()->where('user_id', $student->id)->delete();
            CoursePurchase::query()->where('user_id', $student->id)->delete();
            $student->delete();
        }
    }

    /**
     * @return array<int, Grade> keyed by grade number
     */
    private function seedGrades(): array
    {
        $map = [];

        foreach ([10, 11, 12, 13] as $number) {
            $grade = Grade::query()->updateOrCreate(
                ['slug' => 'grade-'.$number],
                [
                    'title' => 'Grade '.$number,
                    'description' => 'O/L & A/L ICT pathway content for Grade '.$number.' learners.',
                ],
            );

            $map[$number] = $grade;
        }

        return $map;
    }

    /**
     * @return list<User>
     */
    private function seedStudents(): array
    {
        $students = [];

        for ($i = 1; $i <= 20; $i++) {
            $first = $this->firstNames[$i - 1];
            $last = $this->lastNames[array_rand($this->lastNames)];
            $email = sprintf('student%02d@%s', $i, self::DEMO_STUDENT_DOMAIN);

            $user = User::query()->updateOrCreate(
                ['email' => $email],
                [
                    'name' => $first.' '.$last,
                    'password' => Hash::make(self::STUDENT_PASSWORD),
                    'phone' => '07'.random_int(10000000, 99999999),
                    'user_account_status' => 'active',
                ],
            );

            $user->forceFill([
                'email_verified_at' => now()->subDays(random_int(1, 40)),
            ])->save();

            $user->syncRoles(['student']);
            $students[] = $user;
        }

        return $students;
    }

    /**
     * Builds random curriculum for grades 11, 12, and 13.
     * Counts are always greater than 5.
     *
     * @param  array<int, Grade>  $grades
     * @return list<Chapter>
     */
    private function seedCurriculum(array $grades): array
    {
        $created = [];

        foreach ([11, 12, 13] as $gradeNumber) {
            $grade = $grades[$gradeNumber];
            $chapterCount = random_int(6, 9);
            $topics = $this->shuffledCopy($this->chapterTopics);

            for ($c = 1; $c <= $chapterCount; $c++) {
                $topic = $topics[($c - 1) % count($topics)];
                $slug = self::DEMO_CHAPTER_PREFIX.'g'.$gradeNumber.'-ch'.$c.'-'.Str::slug($topic);

                $chapterYoutubeId = $this->youtubeIds[array_rand($this->youtubeIds)];
                $chapterThumb = "https://img.youtube.com/vi/{$chapterYoutubeId}/hqdefault.jpg";

                $chapter = Chapter::query()->create([
                    'grade_id' => $grade->id,
                    'chapter_name' => $topic,
                    'slug' => $slug,
                    'description' => "Grade {$gradeNumber} course covering {$topic}. Built for exam prep and hands-on practice.",
                    'thumbnail_url' => $chapterThumb,
                    'video_url' => null,
                    'sort_order' => $c,
                    'price' => random_int(2500, 9500),
                    'is_published' => true,
                ]);

                $subCount = random_int(6, 8);
                $subTopics = $this->shuffledCopy($this->subChapterTopics);

                for ($s = 1; $s <= $subCount; $s++) {
                    $subTitle = $subTopics[($s - 1) % count($subTopics)];
                    $subYoutubeId = $this->youtubeIds[array_rand($this->youtubeIds)];
                    $subThumb = "https://img.youtube.com/vi/{$subYoutubeId}/hqdefault.jpg";

                    $subChapter = SubChapter::query()->create([
                        'chapter_id' => $chapter->id,
                        'title' => $subTitle,
                        'description' => "{$subTitle} for {$topic}.",
                        'thumbnail_url' => $subThumb,
                        'sort_order' => $s,
                    ]);

                    $videoCount = random_int(6, 8);
                    $titles = $this->shuffledCopy($this->videoTitles);

                    for ($v = 1; $v <= $videoCount; $v++) {
                        $youtubeId = $this->youtubeIds[array_rand($this->youtubeIds)];
                        $minutes = random_int(10, 20);
                        $seconds = $minutes * 60 + random_int(0, 59);

                        SubChapterVideo::query()->create([
                            'sub_chapter_id' => $subChapter->id,
                            'title' => $titles[($v - 1) % count($titles)].' '.$v,
                            'description' => "Watch this {$minutes}-minute lesson on {$subTitle}.",
                            'thumbnail_url' => "https://img.youtube.com/vi/{$youtubeId}/hqdefault.jpg",
                            'video_path' => "https://www.youtube.com/watch?v={$youtubeId}",
                            'duration_seconds' => $seconds,
                            'is_free_preview' => $v === 1,
                            'sort_order' => $v,
                        ]);
                    }
                }

                $created[] = $chapter->load(['subChapters.videos']);
            }
        }

        return $created;
    }

    /**
     * @param  list<User>  $students
     * @param  list<Chapter>  $chapters
     */
    private function seedPurchasesAndProgress(array $students, array $chapters, ?User $admin): void
    {
        $bank = CoursePurchase::bankDetails();
        $chapterPool = collect($chapters);

        foreach ($students as $index => $student) {
            $buyCount = random_int(1, min(4, $chapterPool->count()));
            $bought = $chapterPool->random($buyCount);
            if ($bought instanceof Chapter) {
                $bought = collect([$bought]);
            }

            foreach ($bought->values() as $order => $chapter) {
                $statusRoll = random_int(1, 100);
                if ($statusRoll <= 70) {
                    $status = CoursePurchase::STATUS_COMPLETED;
                } elseif ($statusRoll <= 85) {
                    $status = CoursePurchase::STATUS_AWAITING_CONFIRMATION;
                } elseif ($statusRoll <= 93) {
                    $status = CoursePurchase::STATUS_PENDING_PAYMENT;
                } else {
                    $status = CoursePurchase::STATUS_REJECTED;
                }

                // Guarantee a solid completed set for chart/progress demos.
                if ($index < 12 && $order === 0) {
                    $status = CoursePurchase::STATUS_COMPLETED;
                }

                $purchasedAt = now()->subDays(random_int(1, 45))->subHours(random_int(0, 20));
                $voucher = 'BLMS-DEMO-'.strtoupper(Str::random(8));

                $purchase = new CoursePurchase([
                    'user_id' => $student->id,
                    'chapter_id' => $chapter->id,
                    'voucher_number' => $voucher,
                    'amount' => $chapter->price,
                    'bank_name' => $bank['name'],
                    'bank_account_name' => $bank['account_name'],
                    'bank_account_number' => $bank['account_number'],
                    'bank_branch' => $bank['branch'],
                    'payment_slip_url' => in_array($status, [
                        CoursePurchase::STATUS_AWAITING_CONFIRMATION,
                        CoursePurchase::STATUS_COMPLETED,
                        CoursePurchase::STATUS_REJECTED,
                    ], true)
                        ? 'https://placehold.co/800x1100/png?text=Payment+Slip+'.$voucher
                        : null,
                    'slip_uploaded_at' => in_array($status, [
                        CoursePurchase::STATUS_AWAITING_CONFIRMATION,
                        CoursePurchase::STATUS_COMPLETED,
                        CoursePurchase::STATUS_REJECTED,
                    ], true)
                        ? $purchasedAt->copy()->addHours(random_int(1, 12))
                        : null,
                    'status' => $status,
                    'purchased_at' => $status === CoursePurchase::STATUS_COMPLETED
                        ? $purchasedAt
                        : null,
                    'confirmed_at' => $status === CoursePurchase::STATUS_COMPLETED
                        ? $purchasedAt->copy()->addHours(random_int(2, 48))
                        : null,
                    'confirmed_by' => $status === CoursePurchase::STATUS_COMPLETED
                        ? $admin?->id
                        : null,
                    'admin_note' => $status === CoursePurchase::STATUS_REJECTED
                        ? 'Demo rejection: slip unclear.'
                        : null,
                ]);
                $purchase->created_at = $purchasedAt;
                $purchase->updated_at = $purchasedAt;
                $purchase->save();

                if ($purchase->status !== CoursePurchase::STATUS_COMPLETED) {
                    continue;
                }

                $videos = $chapter->subChapters
                    ->flatMap(fn (SubChapter $sub) => $sub->videos)
                    ->values();

                if ($videos->isEmpty()) {
                    continue;
                }

                $watchCount = random_int(
                    max(5, (int) floor($videos->count() * 0.35)),
                    $videos->count()
                );

                $selected = $videos->random($watchCount);
                if ($selected instanceof SubChapterVideo) {
                    $selected = collect([$selected]);
                }

                foreach ($selected as $videoOffset => $video) {
                    $duration = max(60, (int) ($video->duration_seconds ?? 600));
                    $completeRoll = random_int(1, 100);
                    $isCompleted = $completeRoll <= 55 || $videoOffset < 2;
                    $watched = $isCompleted
                        ? $duration
                        : random_int((int) floor($duration * 0.15), (int) floor($duration * 0.85));

                    $lastWatched = now()
                        ->subDays(random_int(0, 13))
                        ->subHours(random_int(0, 23))
                        ->subMinutes(random_int(0, 59));

                    $progress = VideoProgress::query()->firstOrNew([
                        'user_id' => $student->id,
                        'sub_chapter_video_id' => $video->id,
                    ]);
                    $progress->fill([
                        'watched_seconds' => $watched,
                        'is_completed' => $isCompleted,
                        'completed_at' => $isCompleted ? $lastWatched : null,
                        'last_watched_at' => $lastWatched,
                    ]);
                    $progress->created_at = $lastWatched->copy()->subDays(random_int(0, 5));
                    $progress->updated_at = $lastWatched;
                    $progress->save();
                }
            }
        }
    }

    /**
     * @template T
     *
     * @param  list<T>  $items
     * @return list<T>
     */
    private function shuffledCopy(array $items): array
    {
        $copy = $items;
        shuffle($copy);

        return $copy;
    }
}
