<?php

use App\Mail\NewUserRegisteredMail;
use App\Models\DashboardSetting;
use App\Models\User;
use App\Services\Unsplash\UnsplashImageService;
use Database\Seeders\DashboardSettingsSeeder;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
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

test('administrators can save and clear dashboard collection IDs', function () {
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin->assignRole('admin');

    $this->actingAs($admin, 'sanctum')->getJson('/api/v1/dashboard-settings/unsplash-collections')
        ->assertOk()->assertExactJson(['collection_ids' => []]);
    $this->patchJson('/api/v1/dashboard-settings/unsplash-collections', ['collection_ids' => ['12345', 'Ab_C-d']])
        ->assertOk()->assertExactJson(['collection_ids' => ['12345', 'Ab_C-d']]);
    expect(DashboardSetting::where('slug', 'unsplash_collection_ids')->firstOrFail()->value)->toBe(['12345', 'Ab_C-d']);

    $this->patchJson('/api/v1/dashboard-settings/unsplash-collections', ['collection_ids' => []])
        ->assertOk()->assertExactJson(['collection_ids' => []]);
    expect(DashboardSetting::where('slug', 'unsplash_collection_ids')->firstOrFail()->value)->toBe([]);
});

test('collection settings reject non-admins and invalid IDs without changing saved values', function () {
    $user = User::factory()->create();
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin->assignRole('admin');
    $url = '/api/v1/dashboard-settings/unsplash-collections';

    $this->getJson($url)->assertUnauthorized();
    $this->patchJson($url, ['collection_ids' => ['123']])->assertUnauthorized();
    $this->actingAs($user, 'sanctum')->getJson($url)->assertForbidden();
    $this->patchJson($url, ['collection_ids' => ['123']])->assertForbidden();
    $this->actingAs($admin, 'sanctum')->patchJson($url, ['collection_ids' => ['valid']])->assertOk();
    foreach ([
        [['bad/id'], 'collection_ids.0', 'Collection-IDs dürfen nur Buchstaben, Zahlen, Bindestriche und Unterstriche enthalten.'],
        [['same', 'same'], 'collection_ids.0', 'Jede Collection-ID darf nur einmal eingegeben werden.'],
        [array_fill(0, 21, 'abc'), 'collection_ids', 'Bitte gib höchstens 20 Collection-IDs ein.'],
        [[str_repeat('a', 101)], 'collection_ids.0', 'Eine Collection-ID darf höchstens 100 Zeichen lang sein.'],
    ] as [$invalid, $field, $message]) {
        $response = $this->patchJson($url, ['collection_ids' => $invalid]);
        $response->assertUnprocessable()->assertJsonValidationErrors($field);
        expect($response->json('errors')[$field][0])->toBe($message);
    }
    $this->patchJson($url, [])->assertUnprocessable()->assertJsonValidationErrors('collection_ids');
    $this->getJson($url)->assertExactJson(['collection_ids' => ['valid']]);
});

test('dashboard backgrounds use saved collections and revert to seasonal defaults without affecting the seasonal endpoint', function () {
    Config::set('services.unsplash.collections', ['spring' => 'SPRING_COLLECTION']);
    Cache::flush();
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
    $admin->assignRole('admin');
    $service = Mockery::mock(UnsplashImageService::class);
    $service->shouldReceive('getRandomPhotoFromCollections')->andReturnUsing(
        fn (array $ids, array $filters, ?string $key, int $ttl) => Cache::remember($key, $ttl, fn () => ['id' => implode('-', $ids)])
    );
    $service->shouldReceive('registerDownload');
    $service->shouldReceive('buildVariantUrl')->andReturnUsing(fn (array $photo) => 'https://example.test/'.$photo['id']);
    $this->app->instance(UnsplashImageService::class, $service);
    $url = '/api/v1/unsplash/image/dashboard?season=spring&strategy=daily&response=json';

    $this->getJson($url)->assertOk()->assertJsonPath('url', 'https://example.test/SPRING_COLLECTION');
    $this->actingAs($admin, 'sanctum')->patchJson('/api/v1/dashboard-settings/unsplash-collections', ['collection_ids' => ['abc', 'xyz']])->assertOk();
    Config::set('services.unsplash.collections', []);
    $this->getJson($url)->assertOk()->assertJsonPath('url', 'https://example.test/abc-xyz');
    Config::set('services.unsplash.collections', ['spring' => 'SPRING_COLLECTION']);
    $this->getJson('/api/v1/unsplash/image/seasonal?season=spring&strategy=daily&response=json')
        ->assertOk()->assertJsonPath('url', 'https://example.test/SPRING_COLLECTION');
    $this->patchJson('/api/v1/dashboard-settings/unsplash-collections', ['collection_ids' => []])->assertOk();
    $this->getJson($url)->assertOk()->assertJsonPath('url', 'https://example.test/SPRING_COLLECTION');
});
