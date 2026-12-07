<?php

use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

test('users can update their own name and dynamic social links', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me', [
        'name' => 'Updated Name',
        'social_links' => [
            ['name' => 'LinkedIn', 'url' => 'https://linkedin.com/in/example'],
            ['name' => 'Custom portal', 'url' => 'https://example.com/profile'],
        ],
        'id' => $other->id,
    ])->assertOk()->assertJsonPath('name', 'Updated Name')
        ->assertJsonPath('social_links.1.name', 'Custom portal');

    expect($user->refresh()->social_links)->toHaveCount(2);
    expect($other->refresh()->name)->not->toBe('Updated Name');
    $this->patchJson('/api/v1/me', ['name' => 'Updated Name', 'social_links' => []])
        ->assertOk()->assertJsonPath('social_links', []);
});

test('profile validation rejects unsafe links and unexpected nested data', function () {
    $user = User::factory()->create();

    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me', [
        'name' => 'Name',
        'social_links' => [['name' => 'Bad', 'url' => 'javascript:alert(1)', 'extra' => 'unexpected']],
    ])->assertUnprocessable()->assertJsonValidationErrors(['social_links.0', 'social_links.0.url']);
    expect($user->refresh()->social_links)->toBeNull();
});

test('social links and pending email are not exposed in another users admin listing', function () {
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin->assignRole('admin');
    $user = User::factory()->create(['name' => 'Other User']);
    $user->social_links = [['name' => 'Private', 'url' => 'https://example.com']];
    $user->pending_email = 'pending@example.com';
    $user->save();

    $response = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/users')->assertOk();
    $other = collect($response->json('users'))->firstWhere('id', $user->id);
    expect($other)->not->toHaveKeys(['social_links', 'pending_email', 'pending_email_token']);
    expect($user->toArray())->not->toHaveKeys(['social_links', 'pending_email', 'pending_email_token']);
});

test('guests and unverified users cannot update profile or request an email change', function () {
    $this->patchJson('/api/v1/me', ['name' => 'Name', 'social_links' => []])->assertUnauthorized();
    $this->postJson('/api/v1/me/email-change', ['email' => 'new@example.com', 'current_password' => 'password'])->assertUnauthorized();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user, 'sanctum')->patchJson('/api/v1/me', ['name' => 'Name', 'social_links' => []])->assertForbidden();
    $this->postJson('/api/v1/me/email-change', ['email' => 'new@example.com', 'current_password' => 'password'])->assertForbidden();
});

test('email changes require the current password and an available different address', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'old@example.com']);
    User::factory()->create(['email' => 'taken@example.com']);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/email-change', [
        'email' => 'new@example.com', 'current_password' => 'wrong',
    ])->assertUnprocessable()->assertJsonValidationErrors('current_password');
    $this->postJson('/api/v1/me/email-change', [
        'email' => 'taken@example.com', 'current_password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
    $this->postJson('/api/v1/me/email-change', [
        'email' => 'old@example.com', 'current_password' => 'password',
    ])->assertUnprocessable()->assertJsonValidationErrors('email');
    expect($user->refresh()->pending_email)->toBeNull();
    Notification::assertNothingSent();
});

test('a new email becomes active only after confirmation and the link cannot be reused', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'old@example.com']);

    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/email-change', [
        'email' => 'new@example.com', 'current_password' => 'password',
    ])->assertOk()->assertJsonPath('email', 'old@example.com')->assertJsonPath('pending_email', 'new@example.com')
        ->assertJsonMissingPath('pending_email_token');
    Notification::assertSentOnDemand(ConfirmEmailChange::class, fn ($notification, $channels, $notifiable) => $notifiable->routes['mail'] === 'new@example.com');
    $url = Notification::sent(new AnonymousNotifiable, ConfirmEmailChange::class)->first()->confirmationUrl;
    expect($user->refresh()->email)->toBe('old@example.com');

    $this->getJson($url)->assertOk()->assertJsonPath('message', 'Email address changed and verified.');
    expect($user->refresh()->email)->toBe('new@example.com')
        ->and($user->pending_email)->toBeNull()
        ->and($user->pending_email_token)->toBeNull()
        ->and($user->hasVerifiedEmail())->toBeTrue();
    $this->getJson($url)->assertForbidden();
});

test('old and expired confirmation links cannot change the email', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/email-change', [
        'email' => 'first@example.com', 'current_password' => 'password',
    ])->assertOk();
    $old = Notification::sent(new AnonymousNotifiable, ConfirmEmailChange::class)->last()->confirmationUrl;
    $this->postJson('/api/v1/me/email-change', [
        'email' => 'second@example.com', 'current_password' => 'password',
    ])->assertOk();
    $latest = Notification::sent(new AnonymousNotifiable, ConfirmEmailChange::class)->last()->confirmationUrl;

    $this->getJson($old)->assertForbidden();
    $this->travel(61)->minutes();
    $this->getJson($latest)->assertForbidden();
    expect($user->refresh()->email)->toBe('old@example.com');
});

test('confirmation does not replace an email that was claimed in the meantime', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/email-change', [
        'email' => 'new@example.com', 'current_password' => 'password',
    ])->assertOk();
    $url = Notification::sent(new AnonymousNotifiable, ConfirmEmailChange::class)->first()->confirmationUrl;
    User::factory()->create(['email' => 'new@example.com']);

    $this->getJson($url)->assertStatus(409);
    expect($user->refresh()->email)->toBe('old@example.com');
});

test('changing the password invalidates an outstanding email confirmation link', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'old@example.com']);
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/email-change', [
        'email' => 'new@example.com', 'current_password' => 'password',
    ])->assertOk();
    $url = Notification::sent(new AnonymousNotifiable, ConfirmEmailChange::class)->first()->confirmationUrl;
    $user->password = 'new-password';
    $user->save();

    $this->getJson($url)->assertForbidden();
    expect($user->refresh()->email)->toBe('old@example.com');
});
