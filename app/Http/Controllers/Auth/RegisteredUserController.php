<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\SriLankanMobile;
use App\Support\SriLankanPhone;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class RegisteredUserController extends Controller
{
    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): Response
    {
        // Store one canonical form (0771234567) so +94 / 0 / spaced variants of
        // the same number are treated as duplicates.
        $phone = $request->input('phone');
        if (is_string($phone)) {
            $request->merge(['phone' => SriLankanPhone::normalize($phone) ?? trim($phone)]);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'phone' => ['required', 'string', new SriLankanMobile, 'unique:users,phone'],
            'address' => ['required', 'string', 'max:500'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ], [
            'email.unique' => 'This email is already registered.',
            'phone.unique' => 'This phone number is already registered.',
        ]);

        $user = User::create([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->string('phone')->toString(),
            'address' => trim($request->string('address')->toString()),
            'password' => $request->string('password')->toString(),
        ]);

        $user->forceFill([
            'user_account_status' => 'active',
        ])->save();

        $user->assignRole(Role::findOrCreate('student'));

        event(new Registered($user));

        Auth::login($user);

        $request->session()->regenerate();

        return response()->noContent();
    }
}
