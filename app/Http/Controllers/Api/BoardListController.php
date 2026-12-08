<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\BoardList;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BoardListController extends Controller
{
	public function store(Request $request, Board $board): JsonResponse
	{
		Gate::authorize('view', $board);

		$data = $request->validate([
			'name' => ['required', 'string', 'max:255'],
			'position' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
		]);

		$boardList = $board->lists()->create([
			'name' => $data['name'],
			'position' => $data['position'] ?? (($board->lists()->max('position') ?? -1) + 1),
		]);

		return response()->json($boardList, 201);
	}

	public function reorder(Request $request, Board $board): JsonResponse
	{
		Gate::authorize('update', $board);

		$data = $request->validate([
			'list_ids' => ['required', 'array', 'min:1'],
			'list_ids.*' => ['required', 'uuid', 'distinct'],
		]);

		$existingIds = $board->lists()->pluck('id')->all();
		$requestedIds = $data['list_ids'];

		if (\count($requestedIds) !== \count($existingIds) || array_diff($requestedIds, $existingIds) !== []) {
			throw ValidationException::withMessages([
				'list_ids' => 'The list order must include every list on this board exactly once.',
			]);
		}

		DB::transaction(function () use ($board, $requestedIds) {
			foreach ($requestedIds as $position => $listId) {
				$board->lists()
					->whereKey($listId)
					->update(['position' => $position, 'updated_at' => now()]);
			}
		});

		return response()->json(
			$board->lists()->orderBy('position')->orderBy('id')->get()
		);
	}

	public function update(Request $request, BoardList $boardList): JsonResponse
	{
		Gate::authorize('update', $boardList->board);

		$boardList->update($request->validate([
			'name' => ['sometimes', 'required', 'string', 'max:255'],
			'position' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
			'color' => ['sometimes', 'required', 'string', Rule::in(BoardList::COLORS)],
		], [
			'color.in' => 'Choose a color from the available palette.',
		]));

		return response()->json($boardList);
	}

	public function destroy(BoardList $boardList): JsonResponse
	{
		Gate::authorize('update', $boardList->board);

		$boardList->delete();

		return response()->json(null, 204);
	}
}
