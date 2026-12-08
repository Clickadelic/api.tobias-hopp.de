<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class BoardController extends Controller
{
	public function index(Workspace $workspace): JsonResponse
	{
		Gate::authorize('view', $workspace);

		return response()->json([
			'workspace' => $workspace->only(['uuid', 'name', 'slug']),
			'data' => $workspace->boards()
				->orderBy('position')
				->orderBy('id')
				->get(),
		]);
	}

	public function store(Request $request, Workspace $workspace): JsonResponse
	{
		Gate::authorize('view', $workspace);

		$data = $request->validate([
			'name' => ['required', 'string', 'max:255'],
			'description' => ['nullable', 'string', 'max:5000'],
			'position' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
		]);

		$board = $workspace->boards()->create([
			'name' => $data['name'],
			'description' => $data['description'] ?? null,
			'position' => $data['position'] ?? (($workspace->boards()->max('position') ?? -1) + 1),
		]);

		return response()->json($board, 201);
	}

	public function show(Workspace $workspace, Board $board): JsonResponse
	{
		Gate::authorize('view', $workspace);

		return response()->json($board->load([
			'lists' => fn ($query) => $query->orderBy('position')->orderBy('id'),
			'lists.cards' => fn ($query) => $query->orderBy('position')->orderBy('id'),
		]));
	}

	public function update(Request $request, Board $board): JsonResponse
	{
		Gate::authorize('update', $board);

		$board->update($request->validate([
			'name' => ['sometimes', 'required', 'string', 'max:255'],
			'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
			'position' => ['sometimes', 'integer', 'min:0', 'max:2147483647'],
		]));

		return response()->json($board);
	}

	public function destroy(Board $board): JsonResponse
	{
		Gate::authorize('delete', $board);

		$board->delete();

		return response()->json(null, 204);
	}
}
