<?php

use App\Models\Quote;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('users manage their own quotes and publish them under a chosen handle', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum');

    $this->getJson('/api/v1/me/quote-handle')->assertOk()->assertJsonPath('handle', null);
    $this->postJson('/api/v1/me/quotes', ['text' => 'A quote'])->assertUnprocessable();
    $this->putJson('/api/v1/me/quote-handle', ['handle' => 'tobias'])->assertOk()->assertJsonPath('handle', 'tobias');

    $response = $this->postJson('/api/v1/me/quotes', ['text' => 'A quote', 'author' => 'An author']);
    $id = $response->assertCreated()->assertJsonPath('text', 'A quote')->json('id');
    $this->getJson('/api/v1/me/quotes')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
    $this->getJson("/api/v1/me/quotes/{$id}")->assertOk()->assertJsonPath('author', 'An author');
    $this->patchJson("/api/v1/me/quotes/{$id}", ['text' => 'Updated', 'author' => null])
        ->assertOk()->assertJsonPath('text', 'Updated')->assertJsonPath('author', null);
    $this->assertDatabaseHas('quotes', ['id' => $id, 'user_id' => $user->id, 'text' => 'Updated']);
    $this->deleteJson("/api/v1/me/quotes/{$id}")->assertNoContent();
    $this->assertDatabaseMissing('quotes', ['id' => $id]);
});

test('public endpoints expose only the selected collection and support random selection', function () {
    $owner = User::factory()->create(['quote_handle' => 'tobias']);
    $other = User::factory()->create(['quote_handle' => 'someone-else']);
    $quote = Quote::factory()->for($owner)->create(['text' => 'Public quote']);
    Quote::factory()->for($other)->create(['text' => 'Other quote']);

    $this->getJson('/api/v1/quotes/tobias')->assertOk()->assertJsonCount(1)
        ->assertJsonPath('0.id', $quote->id)->assertJsonMissingPath('0.user_id');
    $this->getJson('/api/v1/quotes/tobias/random')->assertOk()
        ->assertJsonPath('id', $quote->id)->assertJsonMissingPath('user_id');
    $this->getJson('/api/v1/quotes/unknown')->assertNotFound();
    $empty = User::factory()->create(['quote_handle' => 'empty']);
    $this->getJson("/api/v1/quotes/{$empty->quote_handle}")->assertOk()->assertExactJson([]);
    $this->getJson("/api/v1/quotes/{$empty->quote_handle}/random")->assertNotFound();
});

test('guests and unverified users cannot manage collections', function () {
    $this->getJson('/api/v1/me/quotes')->assertUnauthorized();
    $this->putJson('/api/v1/me/quote-handle', ['handle' => 'someone'])->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create(), 'sanctum')
        ->postJson('/api/v1/me/quotes', ['text' => 'Quote'])->assertForbidden();
});

test('quotes cannot be read or changed through another users management endpoints', function () {
    $owner = User::factory()->create(['quote_handle' => 'owner']);
    $other = User::factory()->create(['quote_handle' => 'other']);
    $quote = Quote::factory()->for($owner)->create();
    $this->actingAs($other, 'sanctum');

    $this->getJson('/api/v1/me/quotes')->assertExactJson([]);
    $this->getJson("/api/v1/me/quotes/{$quote->id}")->assertNotFound();
    $this->patchJson("/api/v1/me/quotes/{$quote->id}", ['text' => 'Changed'])->assertNotFound();
    $this->deleteJson("/api/v1/me/quotes/{$quote->id}")->assertNotFound();
    $this->assertDatabaseHas('quotes', ['id' => $quote->id, 'text' => $quote->text]);
    $this->postJson('/api/v1/me/quotes', ['text' => 'Mine', 'user_id' => $owner->id])
        ->assertCreated()->assertJsonPath('author', null)->assertJsonMissingPath('user_id');
    $this->assertDatabaseHas('quotes', ['user_id' => $other->id, 'text' => 'Mine']);
});

test('handles and quote data are validated and handles are unique', function () {
    User::factory()->create(['quote_handle' => 'taken']);
    $user = User::factory()->create(['quote_handle' => 'mine']);
    $this->actingAs($user, 'sanctum');

    $this->putJson('/api/v1/me/quote-handle', ['handle' => 'taken'])->assertUnprocessable()->assertJsonValidationErrors('handle');
    $this->putJson('/api/v1/me/quote-handle', ['handle' => 'Bad Handle'])->assertUnprocessable()->assertJsonValidationErrors('handle');
    $this->putJson('/api/v1/me/quote-handle', ['handle' => 'mine'])->assertOk();
    $this->postJson('/api/v1/me/quotes', ['text' => '   '])->assertUnprocessable()->assertJsonValidationErrors('text');
    $this->postJson('/api/v1/me/quotes', ['text' => str_repeat('x', 5001)])->assertUnprocessable()->assertJsonValidationErrors('text');
    $this->postJson('/api/v1/me/quotes', ['text' => 'Valid', 'author' => str_repeat('a', 256)])
        ->assertUnprocessable()->assertJsonValidationErrors('author');
    $this->putJson('/api/v1/me/quote-handle', ['handle' => 'new-handle'])->assertOk();
    $this->getJson('/api/v1/quotes/mine')->assertNotFound();
    $this->getJson('/api/v1/quotes/new-handle')->assertOk();
});

test('deleting a user removes their quotes and public collection', function () {
    $user = User::factory()->create(['quote_handle' => 'owner']);
    $quote = Quote::factory()->for($user)->create();

    $user->delete();

    $this->assertDatabaseMissing('quotes', ['id' => $quote->id]);
    $this->getJson('/api/v1/quotes/owner')->assertNotFound();
});
