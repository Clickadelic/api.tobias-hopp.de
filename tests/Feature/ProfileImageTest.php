<?php

use App\Models\Media;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('a verified user can upload an image and retrieve its public URL', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $other = User::factory()->create();

    $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/profile-image', [
        'image' => UploadedFile::fake()->image('photo.jpg')->size(2048),
        'user_id' => $other->id,
    ]);

    $response->assertOk()->assertJsonPath('id', $user->id);
    $media = $user->profileImage()->firstOrFail();
    Storage::disk('public')->assertExists($media->path);
    expect($response->json('profile_image_url'))->toBe(route('profile-images.show', $media));
    expect($other->profileImage()->exists())->toBeFalse();
    $this->getJson('/api/v1/me')->assertJsonPath('profile_image_url', route('profile-images.show', $media));
    $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])
        ->assertOk()->assertJsonPath('user.profile_image_url', route('profile-images.show', $media));
    $this->get(route('profile-images.show', $media))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

test('replacing a profile image deletes the previous media and file', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/profile-image', [
        'image' => UploadedFile::fake()->image('first.png'),
    ])->assertOk();
    $old = $user->profileImage()->firstOrFail();

    $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/profile-image', [
        'image' => UploadedFile::fake()->image('second.jpg'),
    ]);

    $response->assertOk();
    $new = $user->profileImage()->firstOrFail();
    expect($new->id)->not->toBe($old->id);
    Storage::disk('public')->assertMissing($old->path);
    Storage::disk('public')->assertExists($new->path);
    $this->assertDatabaseMissing('media', ['id' => $old->id]);
    $this->get(route('profile-images.show', $old))->assertNotFound();
});

test('guests and unverified users cannot upload profile images', function () {
    Storage::fake('public');
    $this->postJson('/api/v1/me/profile-image', ['image' => UploadedFile::fake()->image('photo.jpg')])->assertUnauthorized();
    $user = User::factory()->unverified()->create();
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/profile-image', [
        'image' => UploadedFile::fake()->image('photo.jpg'),
    ])->assertForbidden();
    expect($user->profileImage()->exists())->toBeFalse();
    expect(Storage::disk('public')->allFiles())->toBeEmpty();
});

test('invalid images do not replace the current profile image', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum')->postJson('/api/v1/me/profile-image', [
        'image' => UploadedFile::fake()->image('first.jpg'),
    ])->assertOk();
    $old = $user->profileImage()->firstOrFail();

    $this->postJson('/api/v1/me/profile-image', ['image' => UploadedFile::fake()->create('file.txt', 10, 'text/plain')])
        ->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->postJson('/api/v1/me/profile-image', ['image' => UploadedFile::fake()->image('large.jpg')->size(2049)])
        ->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->postJson('/api/v1/me/profile-image', [])->assertUnprocessable()->assertJsonValidationErrors('image');
    expect($user->profileImage()->firstOrFail()->id)->toBe($old->id);
    Storage::disk('public')->assertExists($old->path);
});

test('public image URLs only serve profile images belonging to existing users', function () {
    Storage::fake('public');
    $user = User::factory()->create();
    $file = UploadedFile::fake()->image('photo.jpg');
    $path = $file->store('profile-images', 'public');
    $image = $user->profileImage()->create([
        'name' => 'Profile image', 'file_name' => basename($path),
        'mime_type' => 'image/jpeg', 'path' => $path, 'disk' => 'public', 'size' => $file->getSize(),
    ]);
    $other = new Media([
        'name' => 'Other image', 'file_name' => basename($path),
        'mime_type' => 'image/jpeg', 'path' => $path, 'disk' => 'public', 'size' => $file->getSize(),
    ]);
    $other->mediable_type = 'App\\Models\\Workspace';
    $other->mediable_id = $user->id;
    $other->save();

    $this->get(route('profile-images.show', $image))->assertOk();
    $this->get(route('profile-images.show', $other))->assertNotFound();
    $user->delete();
    $this->get(route('profile-images.show', $image))->assertNotFound();
    Storage::disk('public')->assertExists($path);
});
