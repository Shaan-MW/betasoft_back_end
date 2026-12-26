<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Grade;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PaymentSlipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
        Storage::fake('public');
    }

    public function test_slip_is_private_and_only_visible_to_owner_and_admin(): void
    {
        $grade = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => 'Algebra',
            'slug' => 'algebra',
            'price' => 1500,
            'is_published' => true,
        ]);

        $owner = $this->student();
        $other = $this->student();
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($owner)->postJson('/api/courses/algebra/purchase', [
            'payment_method' => 'bank',
        ])->assertCreated();

        $upload = $this->actingAs($owner)->post('/api/courses/algebra/payment-slip', [
            'payment_slip' => UploadedFile::fake()->create('slip.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json']);

        $upload->assertOk();
        $url = $upload->json('purchase.payment_slip_url');
        $this->assertStringContainsString('/api/payment-slips/', $url);
        $this->assertStringEndsWith('.pdf', $url);
        $this->assertCount(1, Storage::disk('local')->files('payment-slips'));
        $this->assertCount(0, Storage::disk('public')->allFiles());

        $this->actingAs($owner)->get($url)->assertOk();
        $this->actingAs($admin)->get($url)->assertOk();
        $this->actingAs($other)->getJson($url)->assertForbidden();
    }

    public function test_purchase_requires_a_payment_method(): void
    {
        $grade = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => 'Algebra',
            'slug' => 'algebra',
            'price' => 1500,
            'is_published' => true,
        ]);

        $this->actingAs($this->student())
            ->postJson('/api/courses/algebra/purchase')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['payment_method']);
    }

    public function test_qr_purchase_returns_bank_accounts_and_method(): void
    {
        $grade = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => 'Algebra',
            'slug' => 'algebra',
            'price' => 1500,
            'is_published' => true,
        ]);

        $response = $this->actingAs($this->student())->postJson('/api/courses/algebra/purchase', [
            'payment_method' => 'qr',
        ]);

        $response->assertCreated()
            ->assertJsonPath('purchase.payment_method', 'qr')
            ->assertJsonPath('purchase.bank.account_name', 'K.Chandra Balan')
            ->assertJsonPath('purchase.bank.accounts.0.account_number', '033020201753')
            ->assertJsonPath('purchase.bank.accounts.1.account_number', '016200130030773');
    }

    public function test_slip_larger_than_2mb_is_rejected(): void
    {
        $grade = Grade::query()->create(['title' => 'Grade 10', 'slug' => 'grade-10']);
        Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => 'Algebra',
            'slug' => 'algebra',
            'price' => 1500,
            'is_published' => true,
        ]);

        $student = $this->student();
        $this->actingAs($student)->postJson('/api/courses/algebra/purchase', [
            'payment_method' => 'bank',
        ])->assertCreated();

        $this->actingAs($student)->post('/api/courses/algebra/payment-slip', [
            'payment_slip' => UploadedFile::fake()->create('slip.pdf', 2049, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_blocked_account_loses_its_session(): void
    {
        $student = $this->student();
        $this->actingAs($student)->getJson('/api/user')->assertOk();

        $student->forceFill(['user_account_status' => 'blocked'])->save();

        $this->actingAs($student->fresh())->getJson('/api/my-courses')->assertForbidden();
    }

    private function student(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['user_account_status' => 'active'])->save();
        $user->assignRole('student');

        return $user;
    }
}
