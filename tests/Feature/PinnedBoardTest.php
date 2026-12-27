<?php

use App\Models\Team;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function pinnedBoardWorkspace(User $owner, string $name): Workspace
{
    $team = Team::create(['name' => $name.' team']);
    $team->users()->attach($owner->id, ['role' => Team::ROLE_OWNER]);

    return Workspace::create(['team_id' => $team->id, 'name' => $name]);
}

test('only signed in verified users can access board pins', function () {
    $this->getJson('/api/v1/boards')->assertUnauthorized();
    $this->getJson('/api/v1/me/pinned-board')->assertUnauthorized();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => null])->assertUnauthorized();
    $this->actingAs(User::factory()->unverified()->create(), 'sanctum')
        ->getJson('/api/v1/boards')->assertForbidden();
    $this->getJson('/api/v1/me/pinned-board')->assertForbidden();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => null])->assertForbidden();
});

test('board selector lists every board from the current users workspaces only', function () {
    $user = User::factory()->create();
    $first = pinnedBoardWorkspace($user, 'First');
    $second = pinnedBoardWorkspace($user, 'Second');
    $other = pinnedBoardWorkspace(User::factory()->create(), 'Private');
    $firstBoard = $first->boards()->create(['name' => 'First board']);
    $secondBoard = $second->boards()->create(['name' => 'Second board']);
    $other->boards()->create(['name' => 'Private board']);

    $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/boards')->assertOk()->assertJsonCount(2, 'data');
    expect(collect($response->json('data'))->pluck('id')->all())->toEqualCanonicalizing([$firstBoard->id, $secondBoard->id]);
    $response->assertJsonFragment(['uuid' => $first->uuid, 'name' => $first->name, 'slug' => $first->slug])
        ->assertJsonMissing(['name' => 'Private board']);
});

test('a user can pin and unpin an accessible board independently of other users', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $workspace = pinnedBoardWorkspace($user, 'Shared');
    $workspace->team->users()->attach($other->id, ['role' => Team::ROLE_MEMBER]);
    $board = $workspace->boards()->create(['name' => 'Roadmap']);
    $secondBoard = $workspace->boards()->create(['name' => 'Recipes']);

    $this->actingAs($user, 'sanctum')->getJson('/api/v1/me/pinned-board')->assertOk()->assertJsonPath('board_id', null);
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => $board->id])->assertOk()->assertJsonPath('board_id', $board->id);
    $this->getJson('/api/v1/me/pinned-board')->assertOk()->assertJsonPath('board_id', $board->id);
    $this->assertDatabaseHas('users', ['id' => $user->id, 'pinned_board_id' => $board->id]);
    $this->actingAs($other, 'sanctum')->getJson('/api/v1/me/pinned-board')->assertOk()->assertJsonPath('board_id', null);
    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/pinned-board', ['board_id' => $secondBoard->id])->assertOk()->assertJsonPath('board_id', $secondBoard->id);
    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/pinned-board', ['board_id' => null])->assertOk()->assertJsonPath('board_id', null);
    $this->assertDatabaseHas('users', ['id' => $user->id, 'pinned_board_id' => null]);
});

test('users cannot pin inaccessible boards or invalid ids', function () {
    $user = User::factory()->create();
    $workspace = pinnedBoardWorkspace($user, 'Owned');
    $allowed = $workspace->boards()->create(['name' => 'Allowed']);
    $other = pinnedBoardWorkspace(User::factory()->create(), 'Other')->boards()->create(['name' => 'Private']);

    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/pinned-board', ['board_id' => $allowed->id])->assertOk();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => $other->id])->assertNotFound();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => (string) Str::uuid()])->assertNotFound();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => 'invalid'])->assertUnprocessable()->assertJsonValidationErrors('board_id');
    $this->putJson('/api/v1/me/pinned-board', [])->assertUnprocessable()->assertJsonValidationErrors('board_id');
    $this->assertDatabaseHas('users', ['id' => $user->id, 'pinned_board_id' => $allowed->id]);
});

test('deleting a pinned board clears the pin', function () {
    $user = User::factory()->create();
    $board = pinnedBoardWorkspace($user, 'Owned')->boards()->create(['name' => 'Roadmap']);
    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/pinned-board', ['board_id' => $board->id])->assertOk();

    $board->delete();

    $this->assertDatabaseHas('users', ['id' => $user->id, 'pinned_board_id' => null]);
    $this->actingAs($user->fresh(), 'sanctum')->getJson('/api/v1/me/pinned-board')->assertOk()->assertJsonPath('board_id', null);
});

test('a pin remains clearable when team access is revoked', function () {
    $user = User::factory()->create();
    $workspace = pinnedBoardWorkspace(User::factory()->create(), 'Shared');
    $workspace->team->users()->attach($user->id, ['role' => Team::ROLE_MEMBER]);
    $board = $workspace->boards()->create(['name' => 'Roadmap']);
    $this->actingAs($user, 'sanctum')->putJson('/api/v1/me/pinned-board', ['board_id' => $board->id])->assertOk();
    $workspace->team->users()->detach($user->id);

    $this->getJson('/api/v1/boards')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson('/api/v1/me/pinned-board')->assertOk()->assertJsonPath('board_id', $board->id);
    $this->getJson("/api/v1/workspaces/{$workspace->slug}/boards/{$board->id}")->assertForbidden();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => $board->id])->assertNotFound();
    $this->putJson('/api/v1/me/pinned-board', ['board_id' => null])->assertOk()->assertJsonPath('board_id', null);
});
