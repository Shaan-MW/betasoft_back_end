<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\CoursePurchase;
use App\Models\Grade;
use App\Models\Order;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CartAndOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
        Storage::fake('local');
    }

    public function test_paid_unconfirmed_course_appears_in_my_orders(): void
    {
        $this->course('algebra', 1500);
        $student = $this->student();

        $this->actingAs($student)->postJson('/api/courses/algebra/purchase', [
            'payment_method' => 'bank',
        ])->assertCreated();

        $this->actingAs($student)->post('/api/courses/algebra/payment-slip', [
            'payment_slip' => UploadedFile::fake()->create('slip.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->actingAs($student)
            ->getJson('/api/my-orders')
            ->assertOk()
            ->assertJsonPath('0.status', CoursePurchase::STATUS_AWAITING_CONFIRMATION)
            ->assertJsonPath('0.courses.0.slug', 'algebra')
            ->assertJsonPath('0.courses.0.description', 'Algebra course details')
            ->assertJsonPath('0.continue_path', '/my-orders/purchase/'.$this->purchaseId($student, 'algebra'));

        $purchaseId = $this->purchaseId($student, 'algebra');
        $this->actingAs($student)
            ->getJson('/api/purchases/'.$purchaseId)
            ->assertOk()
            ->assertJsonPath('courses.0.chapter_name', 'Algebra')
            ->assertJsonPath('courses.0.description', 'Algebra course details')
            ->assertJsonPath('courses.0.lessons.0.title', 'Introduction');

        $this->actingAs($student)->getJson('/api/my-courses')->assertOk()->assertJsonCount(0);
    }

    public function test_cart_checkout_creates_one_order_for_selected_courses(): void
    {
        $this->course('algebra', 1500);
        $this->course('physics', 2000);
        $student = $this->student();

        $this->actingAs($student)->postJson('/api/cart', ['slug' => 'algebra'])->assertCreated();
        $this->actingAs($student)->postJson('/api/cart', ['slug' => 'physics'])->assertCreated();

        $this->actingAs($student)
            ->getJson('/api/cart')
            ->assertOk()
            ->assertJsonPath('count', 2)
            ->assertJsonPath('amount', '3500.00');

        $checkout = $this->actingAs($student)->postJson('/api/cart/checkout', [
            'payment_method' => 'qr',
        ]);

        $checkout->assertCreated()
            ->assertJsonPath('order.amount', '3500.00')
            ->assertJsonPath('order.payment_method', 'qr')
            ->assertJsonCount(2, 'order.courses');

        $this->actingAs($student)->getJson('/api/cart')->assertOk()->assertJsonPath('count', 0);

        $orderId = $checkout->json('order.id');

        $this->actingAs($student)->post('/api/orders/'.$orderId.'/payment-slip', [
            'payment_slip' => UploadedFile::fake()->create('receipt.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('order.status', Order::STATUS_AWAITING_CONFIRMATION);

        $this->actingAs($student)
            ->getJson('/api/my-orders')
            ->assertOk()
            ->assertJsonPath('0.status', Order::STATUS_AWAITING_CONFIRMATION)
            ->assertJsonCount(2, '0.courses');

        $this->actingAs($student)
            ->getJson('/api/orders/'.$orderId)
            ->assertOk()
            ->assertJsonPath('courses.0.description', 'Algebra course details')
            ->assertJsonPath('courses.0.lessons.0.title', 'Introduction')
            ->assertJsonPath('courses.1.chapter_name', 'Physics');

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $purchaseId = CoursePurchase::query()->where('order_id', $orderId)->value('id');

        $this->actingAs($admin)->postJson('/api/admin/payments/'.$purchaseId.'/confirm')->assertOk();

        $this->assertSame(2, CoursePurchase::query()->where('order_id', $orderId)->where('status', 'completed')->count());
        $this->actingAs($student)->getJson('/api/my-courses')->assertOk()->assertJsonCount(2);
        $this->actingAs($student)->getJson('/api/my-orders')->assertOk()->assertJsonCount(0);
    }

    public function test_owned_course_cannot_be_added_to_cart(): void
    {
        $chapter = $this->course('algebra', 1500);
        $student = $this->student();

        CoursePurchase::query()->create([
            'user_id' => $student->id,
            'chapter_id' => $chapter->id,
            'voucher_number' => 'BLMS-TEST-OWNED',
            'amount' => 1500,
            'status' => CoursePurchase::STATUS_COMPLETED,
            'purchased_at' => now(),
            'confirmed_at' => now(),
        ]);

        $this->actingAs($student)
            ->postJson('/api/cart', ['slug' => 'algebra'])
            ->assertStatus(409);
    }

    private function course(string $slug, int $price): Chapter
    {
        $grade = Grade::query()->first() ?? Grade::query()->create([
            'title' => 'Grade 10',
            'slug' => 'grade-10',
        ]);

        $chapter = Chapter::query()->forceCreate([
            'grade_id' => $grade->id,
            'chapter_name' => ucfirst($slug),
            'slug' => $slug,
            'description' => ucfirst($slug).' course details',
            'medium' => 'english',
            'price' => $price,
            'is_published' => true,
        ]);

        $chapter->subChapters()->create([
            'title' => 'Introduction',
            'description' => 'First lesson',
            'sort_order' => 1,
        ]);

        return $chapter;
    }

    private function purchaseId(User $student, string $slug): int
    {
        return (int) CoursePurchase::query()
            ->where('user_id', $student->id)
            ->whereHas('chapter', fn ($query) => $query->where('slug', $slug))
            ->value('id');
    }

    private function student(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['user_account_status' => 'active'])->save();
        $user->assignRole('student');

        return $user;
    }
}
