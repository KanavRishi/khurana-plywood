<?php

use App\Domain\Orders\OrderWorkflow;
use App\Models\Cart;
use App\Models\Quotation;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('orders:expire-unpaid', function (OrderWorkflow $w) {
    $this->info($w->expireUnpaid().' expired');
})->purpose('Release stock held by unpaid online orders');

Artisan::command('shop:housekeeping', function () {
    Quotation::where('status', 'quoted')->where('valid_until', '<', today())->update(['status' => 'expired']);
    Cart::whereNull('user_id')->where('updated_at', '<', now()->subDays(30))->delete();
    DB::table('otp_codes')->where('created_at', '<', now()->subDays(2))->delete();
    DB::table('search_logs')->where('created_at', '<', now()->subDays(180))->delete();
})->purpose('Expire old quotations, guest carts and codes');

Artisan::command('shop:create-admin {email} {--name=Owner}', function (string $email) {
    $pw = $this->secret('Password (10 or more characters, letters and numbers)');
    if (strlen((string) $pw) < 10 || ! preg_match('/[A-Za-z]/', $pw) || ! preg_match('/\d/', $pw)) {
        $this->error('Please use at least 10 characters with letters and numbers.');

        return 1;
    }
    $u = User::updateOrCreate(['email' => strtolower($email)], ['name' => $this->option('name'), 'password' => $pw, 'is_staff' => true, 'status' => 'active', 'email_verified_at' => now()]);
    $u->roles()->syncWithoutDetaching([DB::table('roles')->where('slug', 'super-admin')->value('id')]);
    $this->info("$u->email can now sign in to the admin panel.");
})->purpose('Create the first Super Admin, or reset a lost password');

Artisan::command('shop:stock-digest', function (\App\Domain\Reports\ReportService $r) {
    $rows = $r->insights(false)['reorder'];
    if (! $rows) {
        return;
    }
    $to = User::where('is_staff', true)->where('status', 'active')->with('roles')->get()->filter(fn ($u) => $u->allows('purchases.manage'));
    \Illuminate\Support\Facades\Notification::send($to, new \App\Notifications\StockDigest(array_slice($rows, 0, 25), count($rows)));
    $this->info(count($rows).' items reported to '.$to->count().' people');
})->purpose('Email the reorder list to staff who buy stock');

Schedule::command('shop:stock-digest')->dailyAt('08:00');
Schedule::command('orders:expire-unpaid')->everyMinute()->withoutOverlapping();
Schedule::command('shop:housekeeping')->dailyAt('02:30');
