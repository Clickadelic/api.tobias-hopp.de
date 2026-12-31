<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Team;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Team Members", description: "Team membership and ownership")]
class TeamMemberController extends Controller
{
	#[OA\Post(path: "/api/v1/teams/{team}/transfer-ownership", summary: "Transfer team ownership", security: [["sanctum" => []]], tags: ["Team Members"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["user_id"], properties: [new OA\Property(property: "user_id", type: "string", format: "uuid")])), responses: [new OA\Response(response: 200, description: "Ownership transferred"), new OA\Response(response: 422, description: "Invalid target", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function transferOwnership(Request $request, Team $team)
	{
		Gate::authorize('manageMembers', $team);

		$data = $request->validate(['user_id' => ['required', 'uuid']]);
		$target = $team->users()->whereKey($data['user_id'])->first();

		if (!$target || $target->is($request->user())) {
			throw ValidationException::withMessages(['user_id' => 'Choose another member of this team.']);
		}

		DB::transaction(function () use ($team, $target, $request) {
			$team->users()->updateExistingPivot($target->getKey(), ['role' => Team::ROLE_OWNER]);
			$team->users()->updateExistingPivot($request->user()->getKey(), ['role' => Team::ROLE_MEMBER]);
		});

		return response()->json($team->load('users:id,name'));
	}

	#[OA\Patch(path: "/api/v1/teams/{team}/members/{user}", summary: "Update a team member role", security: [["sanctum" => []]], tags: ["Team Members"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string")), new OA\Parameter(name: "user", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["role"], properties: [new OA\Property(property: "role", type: "string", enum: ["owner", "member"])])), responses: [new OA\Response(response: 200, description: "Member updated"), new OA\Response(response: 422, description: "Role update rejected", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function update(Request $request, Team $team, User $user)
	{
		Gate::authorize('manageMembers', $team);

		$data = $request->validate([
			'role' => ['required', Rule::in([Team::ROLE_OWNER, Team::ROLE_MEMBER])],
		]);

		abort_unless($team->hasMember($user), 404);
		$this->guardLastOwner($team, $user, $data['role']);

		$team->users()->updateExistingPivot($user->getKey(), ['role' => $data['role']]);

		return response()->json($team->load('users:id,name'));
	}

	#[OA\Delete(path: "/api/v1/teams/{team}/members/{user}", summary: "Remove a team member", security: [["sanctum" => []]], tags: ["Team Members"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string")), new OA\Parameter(name: "user", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 204, description: "Member removed"), new OA\Response(response: 404, description: "Member not found")])]
	public function destroy(Request $request, Team $team, User $user)
	{
		$isSelf = $request->user()->is($user);

		if (!$isSelf) {
			Gate::authorize('manageMembers', $team);
		}

		abort_unless($team->hasMember($user), 404);
		$this->guardLastOwner($team, $user, Team::ROLE_MEMBER);

		$team->users()->detach($user->getKey());

		return response()->json(null, 204);
	}

	private function guardLastOwner(Team $team, User $user, string $newRole): void
	{
		if ($newRole === Team::ROLE_OWNER || !$team->isOwnedBy($user)) {
			return;
		}

		$ownerCount = $team->users()->wherePivot('role', Team::ROLE_OWNER)->count();

		if ($ownerCount <= 1) {
			throw ValidationException::withMessages(['role' => 'A team must keep at least one owner.']);
		}
	}
}
