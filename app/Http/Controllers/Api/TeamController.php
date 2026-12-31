<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Teams", description: "Team management")]
class TeamController extends Controller
{
	#[OA\Get(path: "/api/v1/teams", summary: "List your teams", security: [["sanctum" => []]], tags: ["Teams"], responses: [new OA\Response(response: 200, description: "Teams")])]
	public function index(Request $request)
	{
		return response()->json(
			$request->user()->teams()->latest('teams.created_at')->get()
		);
	}

	#[OA\Post(path: "/api/v1/teams", summary: "Create a team", security: [["sanctum" => []]], tags: ["Teams"], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["name"], properties: [new OA\Property(property: "name", type: "string", maxLength: 255)])), responses: [new OA\Response(response: 201, description: "Team created", content: new OA\JsonContent(ref: "#/components/schemas/Team")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function store(Request $request)
	{
		Gate::authorize('create', Team::class);

		$data = $request->validate(['name' => ['required', 'string', 'max:255']]);

		$team = DB::transaction(function () use ($data, $request) {
			$team = Team::create($data);
			$team->users()->attach($request->user()->getKey(), ['role' => Team::ROLE_OWNER]);

			return $team;
		});

		return response()->json($team, 201);
	}

	#[OA\Get(path: "/api/v1/teams/{team}", summary: "Get a team", security: [["sanctum" => []]], tags: ["Teams"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string"))], responses: [new OA\Response(response: 200, description: "Team", content: new OA\JsonContent(ref: "#/components/schemas/Team")), new OA\Response(response: 403, description: "Forbidden")])]
	public function show(Team $team)
	{
		Gate::authorize('view', $team);

		return response()->json($team->load('users:id,name'));
	}

	#[OA\Patch(path: "/api/v1/teams/{team}", summary: "Update a team", security: [["sanctum" => []]], tags: ["Teams"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["name"], properties: [new OA\Property(property: "name", type: "string", maxLength: 255)])), responses: [new OA\Response(response: 200, description: "Team updated")])]
	public function update(Request $request, Team $team)
	{
		Gate::authorize('update', $team);

		$team->update($request->validate(['name' => ['required', 'string', 'max:255']]));

		return response()->json($team);
	}

	#[OA\Delete(path: "/api/v1/teams/{team}", summary: "Delete a team", security: [["sanctum" => []]], tags: ["Teams"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string"))], responses: [new OA\Response(response: 204, description: "Team deleted")])]
	public function destroy(Team $team)
	{
		Gate::authorize('delete', $team);

		$team->delete();

		return response()->json(null, 204);
	}
}
