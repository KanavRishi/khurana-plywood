<?php

namespace Tests\Feature;

use App\Notifications\OneTimeCode;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->foundation();
    }

    private function code(): string
    {
        $c = '';
        Notification::assertSentOnDemand(OneTimeCode::class, function ($n) use (&$c) { $c = $n->code; return true; });

        return $c;
    }

    public function test_register_verify_and_sign_out(): void
    {
        Notification::fake();
        $this->postJson('/api/v1/auth/register', ['name' => 'Asha', 'email' => 'Asha@Example.test', 'phone' => '9876543210', 'password' => 'secret-123', 'is_staff' => true])->assertCreated()->assertJsonPath('user.verified', false)->assertJsonPath('user.is_staff', false);
        $this->postJson('/api/v1/auth/verify', ['code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/auth/verify', ['code' => $this->code()])->assertOk()->assertJsonPath('user.verified', true);
        $this->postJson('/api/v1/auth/logout')->assertOk();
        $this->getJson('/api/v1/me')->assertJsonPath('user', null);
        $this->assertNotSame('secret-123', User::first()->password);
    }

    public function test_wrong_password_and_rate_limit(): void
    {
        $u = $this->customer();
        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'nope'])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/login', ['email' => $u->email, 'password' => 'secret-123'])->assertStatus(429);
    }

    public function test_password_reset_does_not_reveal_accounts_and_codes_burn_out(): void
    {
        Notification::fake();
        $u = $this->customer();
        $this->postJson('/api/v1/auth/forgot', ['email' => 'nobody@example.test'])->assertOk()->assertExactJson(['ok' => true]);
        Notification::assertNothingSent();
        $this->postJson('/api/v1/auth/forgot', ['email' => $u->email])->assertOk();
        $code = $this->code();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/reset', ['email' => $u->email, 'code' => $code === '111111' ? '222222' : '111111', 'password' => 'brand-new-1'])->assertStatus(422);
        }
        // Five wrong guesses use the code up, even for the right number.
        $this->postJson('/api/v1/auth/reset', ['email' => $u->email, 'code' => $code, 'password' => 'brand-new-1'])->assertStatus(422);
    }

    public function test_blocking_an_account_ends_its_session(): void
    {
        $u = $this->customer();
        $this->actingAs($u)->getJson('/api/v1/account/orders')->assertOk();
        $u->update(['status' => 'blocked']);
        $this->actingAs($u->fresh())->getJson('/api/v1/account/orders')->assertForbidden();
    }

    public function test_admin_needs_staff_and_permission(): void
    {
        $this->getJson('/api/v1/admin/dashboard')->assertUnauthorized();
        $this->actingAs($this->customer())->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->actingAs($this->staff('order-manager'))->getJson('/api/v1/admin/orders')->assertOk();
        $this->actingAs($this->staff('order-manager'))->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->actingAs($this->staff('order-manager'))->postJson('/api/v1/admin/inventory/adjust', [])->assertForbidden();
        $this->actingAs($this->staff('content-manager'))->postJson('/api/v1/admin/coupons', [])->assertForbidden();
    }

    public function test_staff_cannot_promote_themselves(): void
    {
        $owner = $this->staff();
        $role = $this->actingAs($owner)->postJson('/api/v1/admin/roles', ['name' => 'HR', 'permissions' => ['staff.manage']])->assertOk()->json('data');
        $hr = $this->staff('order-manager');
        $hr->roles()->sync([collect($role)->firstWhere('name', 'HR')['id']]);
        $super = collect($role)->firstWhere('slug', 'super-admin')['id'];
        $this->actingAs($hr->fresh())->putJson("/api/v1/admin/staff/$hr->id", ['name' => 'x', 'email' => $hr->email, 'status' => 'active', 'role_ids' => [$super]])->assertForbidden();
        $this->actingAs($hr->fresh())->putJson("/api/v1/admin/staff/$owner->id", ['name' => 'x', 'email' => $owner->email, 'password' => 'hijacked-pass-1', 'status' => 'active', 'role_ids' => [collect($role)->firstWhere('name', 'HR')['id']]])->assertForbidden();
    }

    public function test_first_admin_command(): void
    {
        $q = 'Password (10 or more characters, letters and numbers)';
        $this->artisan('shop:create-admin', ['email' => 'Boss@Example.test'])->expectsQuestion($q, 'short')->assertFailed();
        $this->artisan('shop:create-admin', ['email' => 'Boss@Example.test'])->expectsQuestion($q, 'long-enough-1')->assertSuccessful();
        $this->assertTrue(User::where('email', 'boss@example.test')->first()->allows('staff.manage'));
    }
}
