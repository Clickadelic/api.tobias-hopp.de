<?php

use App\Models\Team;
use App\Models\User;
use App\Models\Workspace;
use App\Policies\BoardPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function workspaceForBoardTest(User $owner): Workspace
{
	$team = Team::create(['name' => 'Board Team']);
	$team->users()->attach($owner->getKey(), ['role' => Team::ROLE_OWNER]);

	return Workspace::create(['team_id' => $team->id, 'name' => 'Board Workspace']);
}

test('unauthenticated users cannot access workspace boards', function () {
	$workspace = workspaceForBoardTest(User::factory()->create());

	$this->getJson("/api/v1/workspaces/{$workspace->slug}/boards")
		->assertUnauthorized();
});

test('team members can create boards in their workspace', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);

	$this->actingAs($member, 'sanctum')
		->postJson("/api/v1/workspaces/{$workspace->slug}/boards", [
			'name' => 'Product roadmap',
			'description' => 'Work planned for the next release.',
		])
		->assertCreated()
		->assertJsonPath('name', 'Product roadmap')
		->assertJsonPath('workspace_id', $workspace->uuid);

	$this->assertDatabaseHas('boards', [
		'workspace_id' => $workspace->uuid,
		'name' => 'Product roadmap',
	]);
});

test('team members can create lists in their boards', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/boards/{$board->id}/lists", ['name' => 'To do'])
		->assertCreated()
		->assertJsonPath('name', 'To do')
		->assertJsonPath('color', 'slate')
		->assertJsonPath('board_id', $board->id);

	$this->assertDatabaseHas('board_lists', [
		'board_id' => $board->id,
		'name' => 'To do',
		'color' => 'slate',
	]);
});

test('team members can update the color of lists', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);

	$this->actingAs($member, 'sanctum')
		->patchJson("/api/v1/board-lists/{$list->id}", ['color' => 'blue'])
		->assertOk()
		->assertJsonPath('color', 'blue');

	$this->assertDatabaseHas('board_lists', [
		'id' => $list->id,
		'color' => 'blue',
	]);
});

test('unsupported list colors return validation errors', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);

	$this->actingAs($owner, 'sanctum')
		->patchJson("/api/v1/board-lists/{$list->id}", ['color' => 'chartreuse'])
		->assertUnprocessable()
		->assertJsonPath('errors.color.0', 'Choose a color from the available palette.');

	$this->assertDatabaseHas('board_lists', [
		'id' => $list->id,
		'color' => 'slate',
	]);
});

test('users outside the workspace team cannot change list colors', function () {
	$workspace = workspaceForBoardTest(User::factory()->create());
	$board = $workspace->boards()->create(['name' => 'Private roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);

	$this->actingAs(User::factory()->create(), 'sanctum')
		->patchJson("/api/v1/board-lists/{$list->id}", ['color' => 'blue'])
		->assertForbidden();

	$this->assertDatabaseHas('board_lists', [
		'id' => $list->id,
		'color' => 'slate',
	]);
});

test('users outside the workspace team cannot create lists', function () {
	$workspace = workspaceForBoardTest(User::factory()->create());
	$board = $workspace->boards()->create(['name' => 'Private roadmap']);

	$this->actingAs(User::factory()->create(), 'sanctum')
		->postJson("/api/v1/boards/{$board->id}/lists", ['name' => 'To do'])
		->assertForbidden();

	$this->assertDatabaseCount('board_lists', 0);
});

test('board permissions follow workspace team membership and ownership', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$outsider = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$policy = new BoardPolicy;

	expect($policy->view($owner, $board))->toBeTrue();
	expect($policy->update($owner, $board))->toBeTrue();
	expect($policy->delete($owner, $board))->toBeTrue();
	expect($policy->view($member, $board))->toBeTrue();
	expect($policy->update($member, $board))->toBeTrue();
	expect($policy->delete($member, $board))->toBeFalse();
	expect($policy->view($outsider, $board))->toBeFalse();
	expect($policy->update($outsider, $board))->toBeFalse();
	expect($policy->delete($outsider, $board))->toBeFalse();
});

test('workspace members cannot delete boards', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);

	$this->actingAs($member, 'sanctum')
		->deleteJson("/api/v1/boards/{$board->id}")
		->assertForbidden();

	$this->assertDatabaseHas('boards', ['id' => $board->id]);
});

test('workspace team owners can delete boards', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);
	$card = $list->cards()->create(['title' => 'Ship API']);

	$this->actingAs($owner, 'sanctum')
		->deleteJson("/api/v1/boards/{$board->id}")
		->assertNoContent();

	$this->assertDatabaseMissing('boards', ['id' => $board->id]);
	$this->assertDatabaseMissing('board_lists', ['id' => $list->id]);
	$this->assertDatabaseMissing('cards', ['id' => $card->id]);
});

test('team members can delete lists in their boards', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);
	$card = $list->cards()->create(['title' => 'Ship API']);

	$this->actingAs($member, 'sanctum')
		->deleteJson("/api/v1/board-lists/{$list->id}")
		->assertNoContent();

	$this->assertDatabaseMissing('board_lists', ['id' => $list->id]);
	$this->assertDatabaseMissing('cards', ['id' => $card->id]);
});

test('team members can create cards in their board lists', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/board-lists/{$list->id}/cards", ['title' => 'Ship API'])
		->assertCreated()
		->assertJsonPath('title', 'Ship API')
		->assertJsonPath('is_completed', false)
		->assertJsonPath('board_list_id', $list->id);

	$this->assertDatabaseHas('cards', [
		'board_list_id' => $list->id,
		'title' => 'Ship API',
	]);
});

test('team members can mark cards complete and incomplete', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);
	$card = $list->cards()->create(['title' => 'Ship API']);

	$this->actingAs($member, 'sanctum')
		->patchJson("/api/v1/cards/{$card->id}", ['is_completed' => true])
		->assertOk()
		->assertJsonPath('is_completed', true);

	$this->getJson("/api/v1/workspaces/{$workspace->slug}/boards/{$board->id}")
		->assertOk()
		->assertJsonPath('lists.0.cards.0.is_completed', true);

	$this->patchJson("/api/v1/cards/{$card->id}", ['is_completed' => false])
		->assertOk()
		->assertJsonPath('is_completed', false);

	$this->assertDatabaseHas('cards', ['id' => $card->id, 'is_completed' => false]);
});

test('card completion must be a boolean and cannot be changed by outsiders', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);
	$card = $list->cards()->create(['title' => 'Ship API']);

	$this->actingAs($owner, 'sanctum')
		->patchJson("/api/v1/cards/{$card->id}", ['is_completed' => 'yes'])
		->assertUnprocessable()
		->assertJsonValidationErrors('is_completed');

	$this->actingAs(User::factory()->create(), 'sanctum')
		->patchJson("/api/v1/cards/{$card->id}", ['is_completed' => true])
		->assertForbidden();

	$this->assertDatabaseHas('cards', ['id' => $card->id, 'is_completed' => false]);
});

test('users outside the workspace team cannot create cards', function () {
	$workspace = workspaceForBoardTest(User::factory()->create());
	$board = $workspace->boards()->create(['name' => 'Private roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);

	$this->actingAs(User::factory()->create(), 'sanctum')
		->postJson("/api/v1/board-lists/{$list->id}/cards", ['title' => 'Ship API'])
		->assertForbidden();

	$this->assertDatabaseCount('cards', 0);
});

test('team members can delete cards in their boards', function () {
	$owner = User::factory()->create();
	$member = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$workspace->team->users()->attach($member->getKey(), ['role' => Team::ROLE_MEMBER]);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);
	$card = $list->cards()->create(['title' => 'Ship API']);

	$this->actingAs($member, 'sanctum')
		->deleteJson("/api/v1/cards/{$card->id}")
		->assertNoContent();

	$this->assertDatabaseMissing('cards', ['id' => $card->id]);
});

test('board details include lists and cards in position order', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$firstList = $board->lists()->create(['name' => 'Doing', 'position' => 1]);
	$secondList = $board->lists()->create(['name' => 'To do', 'position' => 0]);
	$firstList->update(['color' => 'blue']);
	$firstList->cards()->create(['title' => 'Ship API', 'position' => 1]);
	$secondList->cards()->create(['title' => 'Write tests', 'position' => 0]);

	$this->actingAs($owner, 'sanctum')
		->getJson("/api/v1/workspaces/{$workspace->slug}/boards/{$board->id}")
		->assertOk()
		->assertJsonPath('lists.0.name', 'To do')
		->assertJsonPath('lists.0.color', 'slate')
		->assertJsonPath('lists.0.cards.0.title', 'Write tests')
		->assertJsonPath('lists.1.name', 'Doing')
		->assertJsonPath('lists.1.color', 'blue')
		->assertJsonPath('lists.1.cards.0.title', 'Ship API');
});

test('users outside the workspace team cannot view its boards', function () {
	$workspace = workspaceForBoardTest(User::factory()->create());
	$board = $workspace->boards()->create(['name' => 'Private roadmap']);

	$this->actingAs(User::factory()->create(), 'sanctum')
		->getJson("/api/v1/workspaces/{$workspace->slug}/boards/{$board->id}")
		->assertForbidden();
});

test('a board cannot be loaded through another workspace URL', function () {
	$owner = User::factory()->create();
	$team = Team::create(['name' => 'Board Team']);
	$team->users()->attach($owner->getKey(), ['role' => Team::ROLE_OWNER]);
	$firstWorkspace = Workspace::create(['team_id' => $team->id, 'name' => 'First Workspace']);
	$secondWorkspace = Workspace::create(['team_id' => $team->id, 'name' => 'Second Workspace']);
	$board = $secondWorkspace->boards()->create(['name' => 'Second workspace board']);

	$this->actingAs($owner, 'sanctum')
		->getJson("/api/v1/workspaces/{$firstWorkspace->slug}/boards/{$board->id}")
		->assertNotFound();
});

test('team members can reorder every list on a board', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$firstList = $board->lists()->create(['name' => 'To do']);
	$secondList = $board->lists()->create(['name' => 'Doing']);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/boards/{$board->id}/lists/reorder", [
			'list_ids' => [$secondList->id, $firstList->id],
		])
		->assertOk()
		->assertJsonPath('0.id', $secondList->id)
		->assertJsonPath('1.id', $firstList->id);

	$this->assertDatabaseHas('board_lists', ['id' => $secondList->id, 'position' => 0]);
	$this->assertDatabaseHas('board_lists', ['id' => $firstList->id, 'position' => 1]);
});

test('list reordering cannot include lists from another board', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$otherBoard = $workspace->boards()->create(['name' => 'Other board']);
	$list = $board->lists()->create(['name' => 'To do']);
	$otherList = $otherBoard->lists()->create(['name' => 'Doing']);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/boards/{$board->id}/lists/reorder", [
			'list_ids' => [$list->id, $otherList->id],
		])
		->assertUnprocessable()
		->assertJsonValidationErrors('list_ids');
});

test('team members can move cards between lists on the same board', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$source = $board->lists()->create(['name' => 'To do']);
	$destination = $board->lists()->create(['name' => 'Doing']);
	$sourceFirst = $source->cards()->create(['title' => 'Write tests', 'position' => 0]);
	$card = $source->cards()->create(['title' => 'Ship API', 'position' => 1]);
	$sourceLast = $source->cards()->create(['title' => 'Update docs', 'position' => 2]);
	$destinationFirst = $destination->cards()->create(['title' => 'Review design', 'position' => 0]);
	$destinationLast = $destination->cards()->create(['title' => 'Plan release', 'position' => 1]);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/cards/{$card->id}/move", [
			'board_list_id' => $destination->id,
			'position' => 1,
		])
		->assertOk()
		->assertJsonPath('board_list_id', $destination->id)
		->assertJsonPath('position', 1);

	$this->assertDatabaseHas('cards', [
		'id' => $sourceFirst->id,
		'board_list_id' => $source->id,
		'position' => 0,
	]);
	$this->assertDatabaseHas('cards', [
		'id' => $sourceLast->id,
		'board_list_id' => $source->id,
		'position' => 1,
	]);
	$this->assertDatabaseHas('cards', [
		'id' => $card->id,
		'board_list_id' => $destination->id,
		'position' => 1,
	]);
	$this->assertDatabaseHas('cards', [
		'id' => $destinationFirst->id,
		'board_list_id' => $destination->id,
		'position' => 0,
	]);
	$this->assertDatabaseHas('cards', [
		'id' => $destinationLast->id,
		'board_list_id' => $destination->id,
		'position' => 2,
	]);
});

test('team members can reorder cards within the same list', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);
	$first = $list->cards()->create(['title' => 'Write tests', 'position' => 0]);
	$second = $list->cards()->create(['title' => 'Ship API', 'position' => 1]);
	$third = $list->cards()->create(['title' => 'Update docs', 'position' => 2]);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/cards/{$first->id}/move", [
			'board_list_id' => $list->id,
			'position' => 2,
		])
		->assertOk()
		->assertJsonPath('position', 2);

	$this->assertDatabaseHas('cards', ['id' => $second->id, 'position' => 0]);
	$this->assertDatabaseHas('cards', ['id' => $third->id, 'position' => 1]);
	$this->assertDatabaseHas('cards', ['id' => $first->id, 'position' => 2]);
});

test('cards cannot be moved to a list on another board', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$firstBoard = $workspace->boards()->create(['name' => 'First board']);
	$secondBoard = $workspace->boards()->create(['name' => 'Second board']);
	$source = $firstBoard->lists()->create(['name' => 'To do']);
	$destination = $secondBoard->lists()->create(['name' => 'Doing']);
	$card = $source->cards()->create(['title' => 'Ship API']);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/cards/{$card->id}/move", [
			'board_list_id' => $destination->id,
			'position' => 0,
		])
		->assertUnprocessable()
		->assertJsonValidationErrors('board_list_id');

	$this->assertDatabaseHas('cards', [
		'id' => $card->id,
		'board_list_id' => $source->id,
	]);
});

test('cards require a title when created', function () {
	$owner = User::factory()->create();
	$workspace = workspaceForBoardTest($owner);
	$board = $workspace->boards()->create(['name' => 'Product roadmap']);
	$list = $board->lists()->create(['name' => 'To do']);

	$this->actingAs($owner, 'sanctum')
		->postJson("/api/v1/board-lists/{$list->id}/cards", [])
		->assertUnprocessable()
		->assertJsonValidationErrors('title');

	$this->assertDatabaseCount('cards', 0);
});
