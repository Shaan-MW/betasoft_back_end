<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_users_can_register(): void
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => '+94 77 123 4567',
            'address' => '12 Galle Road, Colombo 03',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertNoContent();

        $user = User::query()->where('email', 'test@example.com')->first();
        $this->assertNotNull($user);
        $this->assertSame('active', $user->user_account_status);
        $this->assertSame('0771234567', $user->phone);
        $this->assertSame('12 Galle Road, Colombo 03', $user->address);
        $this->assertTrue($user->hasRole('student'));
        $this->assertFalse($user->hasRole('admin'));
    }

    public function test_phone_and_address_are_required(): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['phone', 'address']);
        $this->assertGuest();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPhones(): array
    {
        return [
            'letters' => ['not a phone'],
            'too short' => ['077123456'],
            'too long' => ['07712345678'],
            'landline' => ['0112345678'],
            'unused operator' => ['0791234567'],
            'wrong country code' => ['+91 77 123 4567'],
            'missing leading zero' => ['771234567'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('invalidPhones')]
    public function test_phone_must_be_a_sri_lankan_mobile_number(string $phone): void
    {
        $response = $this->postJson('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => $phone,
            'address' => '12 Galle Road, Colombo 03',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['phone']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function validPhones(): array
    {
        return [
            'national' => ['0771234567'],
            'spaced national' => ['077 123 4567'],
            'dashed' => ['077-123-4567'],
            'international' => ['+94771234567'],
            'spaced international' => ['+94 77 123 4567'],
            'double zero' => ['0094771234567'],
            'no plus' => ['94771234567'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('validPhones')]
    public function test_valid_formats_are_stored_in_one_canonical_form(string $phone): void
    {
        $this->postJson('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'phone' => $phone,
            'address' => '12 Galle Road, Colombo 03',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNoContent();

        $this->assertSame('0771234567', User::query()->where('email', 'test@example.com')->value('phone'));
    }

    public function test_phone_number_must_be_unique_even_in_a_different_format(): void
    {
        User::factory()->create(['phone' => '0771234567']);

        $response = $this->postJson('/register', [
            'name' => 'Another User',
            'email' => 'another@example.com',
            'phone' => '+94 77 123 4567',
            'address' => '12 Galle Road, Colombo 03',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['phone'])
            ->assertJsonPath('errors.phone.0', 'This phone number is already registered.');
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'another@example.com']);
    }
}
