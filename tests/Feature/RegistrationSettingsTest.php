<?php

use App\Mail\NewUserRegisteredMail;
use App\Models\DashboardSetting;
use App\Models\User;
use Database\Seeders\DashboardSettingsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('registration defaults to open and can create an account', function () {
    Notification::fake();
    Mail::fake();

    $this->getJson('/api/auth/registration')->assertOk()->assertJsonPath('registration_enabled', true);
    $this->postJson('/api/auth/register', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertCreated();

    $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);
    Notification::assertSentTo(User::where('email', 'jane@example.com')->firstOrFail(), VerifyEmail::class);
    Mail::assertQueued(NewUserRegisteredMail::class);
});

test('administrators can close and reopen registration without affecting admin user creation', function () {
    Notification::fake();
    Mail::fake();
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    $admin->assignRole('admin');

    $this->actingAs($admin, 'sanctum')->patchJson('/api/v1/dashboard-settings/registration', ['registration_enabled' => false])
        ->assertOk()->assertJsonPath('registration_enabled', false);
    $this->getJson('/api/auth/registration')->assertOk()->assertJsonPath('registration_enabled', false);

    $this->postJson('/api/auth/register', [
        'name' => 'Jane Doe', 'email' => 'jane@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertForbidden()->assertJsonPath('message', 'Registration is currently closed.');
    $this->assertDatabaseMissing('users', ['email' => 'jane@example.com']);

    $this->actingAs($admin, 'sanctum')->postJson('/api/v1/users', [
        'name' => 'Admin Created', 'email' => 'created@example.com',
    ])->assertCreated();
    $this->assertDatabaseHas('users', ['email' => 'created@example.com']);

    $this->actingAs($admin, 'sanctum')->patchJson('/api/v1/dashboard-settings/registration', ['registration_enabled' => true])
        ->assertOk()->assertJsonPath('registration_enabled', true);
    $this->getJson('/api/auth/registration')->assertJsonPath('registration_enabled', true);
    $this->postJson('/api/auth/register', [
        'name' => 'Jane Doe', 'email' => 'jane@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertCreated();
    $this->assertDatabaseHas('users', ['email' => 'jane@example.com']);
    Notification::assertSentTo(User::where('email', 'jane@example.com')->firstOrFail(), VerifyEmail::class);
    Mail::assertQueued(NewUserRegisteredMail::class);
});

test('only administrators can read or change the setting', function () {
    $user = User::factory()->create();
    Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);
    $user->assignRole('user');

    $this->getJson('/api/v1/dashboard-settings/registration')->assertUnauthorized();
    $this->patchJson('/api/v1/dashboard-settings/registration', ['registration_enabled' => false])->assertUnauthorized();
    $this->actingAs($user, 'sanctum')->getJson('/api/v1/dashboard-settings/registration')->assertForbidden();
    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/dashboard-settings/registration', ['registration_enabled' => false])->assertForbidden();
    $this->assertDatabaseMissing('dashboard_settings', ['slug' => 'registration_enabled']);
});

test('invalid setting values are rejected and seeding preserves a closed setting', function () {
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin->assignRole('admin');
    $this->seed(DashboardSettingsSeeder::class);

    $this->actingAs($admin, 'sanctum')->patchJson('/api/v1/dashboard-settings/registration', ['registration_enabled' => 'no'])
        ->assertUnprocessable()->assertJsonValidationErrors('registration_enabled');
    $this->actingAs($admin, 'sanctum')->patchJson('/api/v1/dashboard-settings/registration', ['registration_enabled' => false])->assertOk();

    $this->seed(DashboardSettingsSeeder::class);
    $setting = DashboardSetting::where('slug', 'registration_enabled')->firstOrFail();
    expect($setting->value)->toBeFalse()->and($setting->name)->toBe('Registrierung aktiviert');
});
