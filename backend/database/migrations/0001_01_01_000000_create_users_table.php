<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name', 120);
            $t->string('email')->unique();
            $t->string('phone', 20)->nullable()->index();
            $t->timestamp('email_verified_at')->nullable();
            $t->string('password');
            $t->boolean('is_staff')->default(false)->index();
            $t->string('status', 20)->default('active')->index(); // active | blocked
            $t->string('locale', 5)->default('en');
            $t->boolean('marketing_consent')->default(false);
            $t->decimal('discount_percent', 5, 2)->default(0); // standing customer-specific discount
            $t->text('staff_note')->nullable();
            $t->rememberToken();
            $t->timestamps();
        });
        Schema::create('otp_codes', function (Blueprint $t) {
            $t->id();
            $t->string('email')->index();
            $t->string('purpose', 30); // verify_email | reset_password
            $t->string('code_hash');
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->timestamp('expires_at');
            $t->timestamp('used_at')->nullable();
            $t->timestamps();
        });
        Schema::create('sessions', function (Blueprint $t) {
            $t->string('id')->primary();
            $t->foreignId('user_id')->nullable()->index();
            $t->string('ip_address', 45)->nullable();
            $t->text('user_agent')->nullable();
            $t->longText('payload');
            $t->integer('last_activity')->index();
        });
        Schema::create('roles', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 80);
            $t->boolean('is_system')->default(false);
            $t->timestamps();
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id();
            $t->string('slug', 60)->unique();
            $t->string('name', 120);
            $t->string('group', 60);
        });
        Schema::create('permission_role', function (Blueprint $t) {
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $t->primary(['role_id', 'permission_id']);
        });
        Schema::create('role_user', function (Blueprint $t) {
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('role_id')->constrained()->cascadeOnDelete();
            $t->primary(['user_id', 'role_id']);
        });
        Schema::create('customer_addresses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('label', 40)->nullable();
            $t->string('name', 120);
            $t->string('phone', 20);
            $t->string('line1');
            $t->string('line2')->nullable();
            $t->string('city', 80);
            $t->string('state', 60);
            $t->string('pincode', 6);
            $t->boolean('is_default')->default(false);
            $t->timestamps();
        });
        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 80)->primary();
            $t->jsonb('value')->nullable();
            $t->timestamps();
        });
        Schema::create('sequences', function (Blueprint $t) {
            $t->string('name', 60)->primary();
            $t->unsignedBigInteger('value')->default(0);
        });
        Schema::create('audit_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action', 80)->index();
            $t->nullableMorphs('subject');
            $t->jsonb('before')->nullable();
            $t->jsonb('after')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent()->index();
        });
        Schema::create('notifications', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->string('type');
            $t->morphs('notifiable');
            $t->jsonb('data');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['notifications', 'audit_logs', 'sequences', 'settings', 'customer_addresses', 'role_user', 'permission_role', 'permissions', 'roles', 'sessions', 'otp_codes', 'users'] as $x) {
            Schema::dropIfExists($x);
        }
    }
};
