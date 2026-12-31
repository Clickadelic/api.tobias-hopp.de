<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Board;
use App\Models\Workspace;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Boards", description: "Workspace boards")]
class BoardController extends Controller
{
	#[OA\Get(path: "/api/v1/workspaces/{workspace}/boards", summary: "List workspace boards", security: [["sanctum" => []]], tags: ["Boards"], parameters: [new OA\Parameter(name: "workspace", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 200, description: "Boards"), new OA\Response(response: 403, description: "Forbidden"), new OA\Response(response: 404, description: "Workspace not found")])]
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

	#[OA\Post(path: "/api/v1/workspaces/{workspace}/boards", summary: "Create a board", security: [["sanctum" => []]], tags: ["Boards"], parameters: [new OA\Parameter(name: "workspace", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["name"], properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "description", type: "string", maxLength: 5000, nullable: true), new OA\Property(property: "position", type: "integer", minimum: 0)])), responses: [new OA\Response(response: 201, description: "Board created", content: new OA\JsonContent(ref: "#/components/schemas/Board")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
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

	#[OA\Get(path: "/api/v1/workspaces/{workspace}/boards/{board}", summary: "Get a board with lists and cards", security: [["sanctum" => []]], tags: ["Boards"], parameters: [new OA\Parameter(name: "workspace", in: "path", required: true, schema: new OA\Schema(type: "string")), new OA\Parameter(name: "board", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 200, description: "Board details"), new OA\Response(response: 404, description: "Board or workspace not found")])]
	public function show(Workspace $workspace, Board $board): JsonResponse
	{
		Gate::authorize('view', $workspace);

		return response()->json($board->load([
			'lists' => fn ($query) => $query->orderBy('position')->orderBy('id'),
			'lists.cards' => fn ($query) => $query->orderBy('position')->orderBy('id'),
		]));
	}

	#[OA\Patch(path: "/api/v1/boards/{board}", summary: "Update a board", security: [["sanctum" => []]], tags: ["Boards"], parameters: [new OA\Parameter(name: "board", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(content: new OA\JsonContent(properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "description", type: "string", maxLength: 5000, nullable: true), new OA\Property(property: "position", type: "integer", minimum: 0)])), responses: [new OA\Response(response: 200, description: "Board updated"), new OA\Response(response: 403, description: "Forbidden")])]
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

	#[OA\Delete(path: "/api/v1/boards/{board}", summary: "Delete a board", security: [["sanctum" => []]], tags: ["Boards"], parameters: [new OA\Parameter(name: "board", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 204, description: "Board deleted"), new OA\Response(response: 403, description: "Forbidden")])]
	public function destroy(Board $board): JsonResponse
	{
		Gate::authorize('delete', $board);

		$board->delete();

		return response()->json(null, 204);
	}
}
