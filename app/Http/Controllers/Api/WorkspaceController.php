<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

use App\Models\Workspace;
use Illuminate\Support\Facades\Gate;
use App\Models\Team;
use App\Http\Requests\StoreWorkspaceRequest;
use App\Http\Requests\UpdateWorkspaceRequest;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Workspaces", description: "Team workspaces")]
class WorkspaceController extends Controller
{
	/**
	 * Display a listing of the resource.
	 */
	#[OA\Get(path: "/api/v1/workspaces", summary: "List workspaces", security: [["sanctum" => []]], tags: ["Workspaces"], parameters: [new OA\Parameter(name: "per_page", in: "query", schema: new OA\Schema(type: "integer", minimum: 1, maximum: 50)), new OA\Parameter(name: "team_id", in: "query", schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 200, description: "Paginated workspaces")])]
	public function index(Request $request)
	{
		$perPage = min(max((int) $request->query('per_page', 10), 1), 50);
		$workspaces = Workspace::query()
			->whereIn('team_id', $request->user()->teams()->select('teams.id'))
			->when($request->query('team_id'), fn ($q, $teamId) => $q->where('team_id', $teamId))
			->latest()
			->paginate($perPage)
			->withQueryString();

		return response()->json($workspaces);
	}

	/**
	 * Show the form for creating a new resource.
	 */
	public function create()
	{
		//
	}

	/**
	 * Store a newly created resource in storage.
	 */
	#[OA\Post(path: "/api/v1/workspaces", summary: "Create a workspace", security: [["sanctum" => []]], tags: ["Workspaces"], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["team_id", "name"], properties: [new OA\Property(property: "team_id", type: "string", format: "uuid"), new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "description", type: "string", nullable: true)])), responses: [new OA\Response(response: 201, description: "Workspace created", content: new OA\JsonContent(ref: "#/components/schemas/Workspace")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function store(StoreWorkspaceRequest $request)
	{
		$team = Team::findOrFail($request->validated('team_id'));
		Gate::authorize('createWorkspace', $team);

		$workspace = Workspace::create($request->validated());

		return response()->json($workspace, 201);
	}

	/**
	 * Display the specified resource.
	 */
	#[OA\Get(path: "/api/v1/workspaces/{workspace}", summary: "Get a workspace", security: [["sanctum" => []]], tags: ["Workspaces"], parameters: [new OA\Parameter(name: "workspace", in: "path", required: true, schema: new OA\Schema(type: "string"))], responses: [new OA\Response(response: 200, description: "Workspace", content: new OA\JsonContent(ref: "#/components/schemas/Workspace")), new OA\Response(response: 403, description: "Forbidden"), new OA\Response(response: 404, description: "Workspace not found")])]
	public function show(Workspace $workspace)
	{
		Gate::authorize('view', $workspace);

		return response()->json($workspace);
	}

	/**
	 * Show the form for editing the specified resource.
	 */
	public function edit(Workspace $workspace)
	{
		//
	}

	/**
	 * Update the specified resource in storage.
	 */
	#[OA\Patch(path: "/api/v1/workspaces/{workspace}", summary: "Update a workspace", security: [["sanctum" => []]], tags: ["Workspaces"], parameters: [new OA\Parameter(name: "workspace", in: "path", required: true, schema: new OA\Schema(type: "string"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["name"], properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "description", type: "string", nullable: true)])), responses: [new OA\Response(response: 200, description: "Workspace updated"), new OA\Response(response: 403, description: "Forbidden")])]
	public function update(UpdateWorkspaceRequest $request, Workspace $workspace)
	{
		Gate::authorize('update', $workspace);

		$workspace->update($request->validated());

		return response()->json($workspace);
	}

	/**
	 * Remove the specified resource from storage.
	 */
	#[OA\Delete(path: "/api/v1/workspaces/{workspace}", summary: "Delete a workspace", security: [["sanctum" => []]], tags: ["Workspaces"], parameters: [new OA\Parameter(name: "workspace", in: "path", required: true, schema: new OA\Schema(type: "string"))], responses: [new OA\Response(response: 204, description: "Workspace deleted"), new OA\Response(response: 403, description: "Forbidden")])]
	public function destroy(Workspace $workspace)
	{
		Gate::authorize('delete', $workspace);

		$workspace->delete();

		return response()->json(null, 204);
	}
}
