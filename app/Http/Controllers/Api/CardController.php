<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BoardList;
use App\Models\Card;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CardController extends Controller
{
	public function store(Request $request, BoardList $boardList): JsonResponse
	{
		Gate::authorize('view', $boardList->board);

		$data = $request->validate([
			'title' => ['required', 'string', 'max:255'],
			'description' => ['nullable', 'string', 'max:5000'],
			'position' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
		]);

		$card = $boardList->cards()->create([
			'title' => $data['title'],
			'description' => $data['description'] ?? null,
			'position' => $data['position'] ?? (($boardList->cards()->max('position') ?? -1) + 1),
		]);

		return response()->json($card, 201);
	}

	public function move(Request $request, Card $card): JsonResponse
	{
		$sourceList = $card->boardList;
		Gate::authorize('update', $sourceList->board);

		$data = $request->validate([
			'board_list_id' => ['required', 'uuid'],
			'position' => ['required', 'integer', 'min:0', 'max:2147483647'],
		]);

		$destinationList = BoardList::query()
			->whereKey($data['board_list_id'])
			->where('board_id', $sourceList->board_id)
			->first();

		if (!$destinationList) {
			throw ValidationException::withMessages([
				'board_list_id' => 'Choose a list on the same board.',
			]);
		}

		DB::transaction(function () use ($card, $sourceList, $destinationList, $data) {
			$lockedCard = Card::query()
				->whereKey($card->getKey())
				->lockForUpdate()
				->firstOrFail();
			$sourceListId = (string) $lockedCard->getAttribute('board_list_id');
			$destinationListId = (string) $destinationList->getKey();

			$lists = BoardList::query()
				->whereIn('id', array_unique([$sourceListId, $destinationListId]))
				->where('board_id', $sourceList->board_id)
				->orderBy('id')
				->lockForUpdate()
				->get()
				->keyBy('id');

			$lockedSource = $lists->get($sourceListId);
			$lockedDestination = $lists->get($destinationListId);

			if (!$lockedSource || !$lockedDestination) {
				throw ValidationException::withMessages([
					'board_list_id' => 'Choose a list on the same board.',
				]);
			}

			$sourceCards = $lockedSource->cards()
				->orderBy('position')
				->orderBy('id')
				->lockForUpdate()
				->get()
				->reject(fn (Card $sourceCard) => $sourceCard->is($lockedCard))
				->values()
				->all();

			if ($lockedSource->is($lockedDestination)) {
				$destinationCards = $sourceCards;
			} else {
				foreach ($sourceCards as $position => $sourceCard) {
					$sourceCard->update(['position' => $position]);
				}

				$destinationCards = $lockedDestination->cards()
					->orderBy('position')
					->orderBy('id')
					->lockForUpdate()
					->get()
					->all();
			}

			$position = min($data['position'], \count($destinationCards));
			array_splice($destinationCards, $position, 0, [$lockedCard]);

			foreach ($destinationCards as $newPosition => $destinationCard) {
				$destinationCard->update([
					'board_list_id' => $lockedDestination->getKey(),
					'position' => $newPosition,
				]);
			}
		});

		return response()->json($card->fresh());
	}

	public function update(Request $request, Card $card): JsonResponse
	{
		Gate::authorize('update', $card->boardList->board);

		$data = $request->validate([
			'title' => ['sometimes', 'required', 'string', 'max:255'],
			'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
			'is_completed' => ['sometimes', 'required', 'boolean'],
		]);

		$card->update($data);

		return response()->json($card);
	}

	public function destroy(Card $card): JsonResponse
	{
		Gate::authorize('update', $card->boardList->board);

		$card->delete();

		return response()->json(null, 204);
	}
}
