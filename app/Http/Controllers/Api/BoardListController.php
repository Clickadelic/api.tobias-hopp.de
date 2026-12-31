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
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Board Lists", description: "Lists within a board")]
class BoardListController extends Controller
{
	#[OA\Post(path: "/api/v1/boards/{board}/lists", summary: "Create a board list", security: [["sanctum" => []]], tags: ["Board Lists"], parameters: [new OA\Parameter(name: "board", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["name"], properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "position", type: "integer", minimum: 0)])), responses: [new OA\Response(response: 201, description: "List created", content: new OA\JsonContent(ref: "#/components/schemas/BoardList")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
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

	#[OA\Post(path: "/api/v1/boards/{board}/lists/reorder", summary: "Reorder board lists", security: [["sanctum" => []]], tags: ["Board Lists"], parameters: [new OA\Parameter(name: "board", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["list_ids"], properties: [new OA\Property(property: "list_ids", type: "array", items: new OA\Items(type: "string", format: "uuid"))])), responses: [new OA\Response(response: 200, description: "Reordered lists"), new OA\Response(response: 422, description: "Invalid list order", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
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

	#[OA\Patch(path: "/api/v1/board-lists/{boardList}", summary: "Update a board list", security: [["sanctum" => []]], tags: ["Board Lists"], parameters: [new OA\Parameter(name: "boardList", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(content: new OA\JsonContent(properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "position", type: "integer", minimum: 0), new OA\Property(property: "color", type: "string", enum: ["slate", "red", "orange", "amber", "green", "teal", "blue", "indigo", "violet", "pink"])])), responses: [new OA\Response(response: 200, description: "List updated"), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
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

	#[OA\Delete(path: "/api/v1/board-lists/{boardList}", summary: "Delete a board list", security: [["sanctum" => []]], tags: ["Board Lists"], parameters: [new OA\Parameter(name: "boardList", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 204, description: "List deleted"), new OA\Response(response: 403, description: "Forbidden")])]
	public function destroy(BoardList $boardList): JsonResponse
	{
		Gate::authorize('update', $boardList->board);

		$boardList->delete();

		return response()->json(null, 204);
	}
}
