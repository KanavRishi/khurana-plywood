<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Cart\CartService;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\OneTimeCode;
use App\Support\BusinessException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public static function profile(?User $u): ?array
    {
        if (! $u) {
            return null;
        }
        $b = $u->business;

        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'verified' => (bool) $u->email_verified_at, 'is_staff' => $u->is_staff, 'permissions' => $u->permissionSlugs(), 'wholesale' => $u->isWholesale(), 'marketing_consent' => $u->marketing_consent,
            'business' => $b ? $b->only('legal_name', 'trade_name', 'gstin', 'business_type', 'status', 'status_note', 'credit_limit', 'credit_days') + ['credit_used' => \App\Support\Num::money(\App\Domain\Orders\CheckoutService::outstanding($u->id))] : null];
    }

    public function me() { return ['user' => self::profile(auth()->user())]; }

    public function register(Request $r, CartService $carts)
    {
        $d = $r->validate(['name' => 'required|string|max:120', 'email' => 'required|email:rfc|max:190', 'phone' => ['required', 'regex:/^(\+?91)?[6-9]\d{9}$/'], 'password' => ['required', Password::min(8)->letters()->numbers()]]);
        $d['email'] = strtolower($d['email']);
        if (User::where('email', $d['email'])->exists()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['email' => 'An account with this email already exists. Please sign in.']);
        }
        $u = User::create($d + ['locale' => app()->getLocale()])->refresh();
        $this->sendCode($u->email, 'verify_email');
        $this->signIn($r, $u, $carts);

        return response()->json(['user' => self::profile($u)], 201);
    }

    public function login(Request $r, CartService $carts)
    {
        $d = $r->validate(['email' => 'required|email', 'password' => 'required|string|max:200', 'remember' => 'boolean']);
        $u = User::where('email', strtolower($d['email']))->first();
        // Always hash once, so timing does not reveal whether the email exists.
        $ok = Hash::check($d['password'], $u->password ?? '$2y$12$ORzH3TiHOD9X2aAeOqpbZ.KkhLrclj9/pAlKA53qnXRrjKWgGbcie');
        if (! $u || ! $ok) {
            throw new BusinessException('That email and password do not match.', 'credentials', 422);
        }
        if ($u->status !== 'active') {
            throw new BusinessException('This account has been blocked. Please contact the store.', 'blocked', 403);
        }
        $this->signIn($r, $u, $carts, $d['remember'] ?? false);

        return ['user' => self::profile($u)];
    }

    private function signIn(Request $r, User $u, CartService $carts, bool $remember = false): void
    {
        Auth::login($u, $remember);
        $r->session()->regenerate();
        $carts->mergeGuest($u);
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return ['ok' => true];
    }

    private function sendCode(string $email, string $purpose): void
    {
        $code = (string) random_int(100000, 999999);
        DB::table('otp_codes')->where('email', $email)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);
        DB::table('otp_codes')->insert(['email' => $email, 'purpose' => $purpose, 'code_hash' => hash_hmac('sha256', $code, config('app.key')), 'expires_at' => now()->addMinutes(10), 'created_at' => now(), 'updated_at' => now()]);
        Notification::route('mail', $email)->notify((new OneTimeCode($code, $purpose))->locale(app()->getLocale()));
    }

    private function checkCode(string $email, string $purpose, string $code): void
    {
        // The attempt is counted in its own transaction, so a failed guess is never rolled back.
        $ok = DB::transaction(function () use ($email, $purpose, $code) {
            $row = DB::table('otp_codes')->where('email', $email)->where('purpose', $purpose)->whereNull('used_at')->where('expires_at', '>', now())->orderByDesc('id')->lockForUpdate()->first();
            if (! $row || $row->attempts >= 5) {
                return false;
            }
            $match = hash_equals($row->code_hash, hash_hmac('sha256', $code, config('app.key')));
            DB::table('otp_codes')->where('id', $row->id)->update($match ? ['used_at' => now()] : ['attempts' => $row->attempts + 1]);

            return $match;
        });
        if (! $ok) {
            throw new BusinessException('That code is wrong or has expired. Request a new one.', 'code');
        }
    }

    public function resend(Request $r)
    {
        if (! $r->user()->email_verified_at) {
            $this->sendCode($r->user()->email, 'verify_email');
        }

        return ['ok' => true];
    }

    public function verify(Request $r)
    {
        $this->checkCode($r->user()->email, 'verify_email', $r->validate(['code' => 'required|digits:6'])['code']);
        $r->user()->forceFill(['email_verified_at' => now()])->save();
        // Orders placed earlier as a guest with this proven address join the account.
        \App\Models\Order::whereNull('user_id')->whereRaw('lower(email) = ?', [$r->user()->email])->update(['user_id' => $r->user()->id]);

        return ['user' => self::profile($r->user())];
    }

    public function forgot(Request $r)
    {
        $email = strtolower($r->validate(['email' => 'required|email'])['email']);
        if (User::where('email', $email)->exists()) {
            $this->sendCode($email, 'reset_password');
        }

        return ['ok' => true]; // same answer either way
    }

    public function reset(Request $r)
    {
        $d = $r->validate(['email' => 'required|email', 'code' => 'required|digits:6', 'password' => ['required', Password::min(8)->letters()->numbers()]]);
        $email = strtolower($d['email']);
        $this->checkCode($email, 'reset_password', $d['code']);
        $u = User::where('email', $email)->firstOrFail();
        // A fresh remember token signs out remembered devices.
        $u->forceFill(['password' => $d['password'], 'remember_token' => \Illuminate\Support\Str::random(60), 'email_verified_at' => $u->email_verified_at ?? now()])->save();

        return ['ok' => true];
    }
}
