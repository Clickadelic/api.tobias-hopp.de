<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\TeamInvitationMail;
use App\Models\Team;
use App\Models\TeamInvitation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Team Invitations", description: "Invitations and team joining")]
class TeamInvitationController extends Controller
{
	private const EXPIRES_IN_DAYS = 7;

	// public function index(Team $team)
	// {
	// 	Gate::authorize('manageMembers', $team);

	// 	return response()->json(
	// 		$team->invitations()->where('expires_at', '>', now())->latest()->get()
	// 	);
	// }

	#[OA\Get(path: "/api/v1/teams/{team}/invitations", summary: "List pending invitations", security: [["sanctum" => []]], tags: ["Team Invitations"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string"))], responses: [new OA\Response(response: 200, description: "Pending invitations")])]
	public function index(Team $team)
	{
		Gate::authorize('manageMembers', $team);

		return response()->json(
			$team->invitations()
				->where('expires_at', '>', now())
				->latest()
				->get()
		);
	}

	#[OA\Post(path: "/api/v1/teams/{team}/invitations", summary: "Invite a user to a team", security: [["sanctum" => []]], tags: ["Team Invitations"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string"))], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["email"], properties: [new OA\Property(property: "email", type: "string", format: "email"), new OA\Property(property: "role", type: "string", enum: ["owner", "member"])])), responses: [new OA\Response(response: 201, description: "Invitation created", content: new OA\JsonContent(ref: "#/components/schemas/TeamInvitation")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function store(Request $request, Team $team)
	{
		Gate::authorize('manageMembers', $team);

		$data = $request->validate([
			'email' => ['required', 'email', 'max:255'],
			'role' => ['sometimes', Rule::in([Team::ROLE_OWNER, Team::ROLE_MEMBER])],
		]);
		$email = Str::lower($data['email']);

		if ($team->users()->whereRaw('lower(email) = ?', [$email])->exists()) {
			throw ValidationException::withMessages(['email' => 'This person is already a member of the team.']);
		}

		$plainToken = Str::random(48);

		$invitation = DB::transaction(function () use ($team, $email, $data, $request, $plainToken) {
			$team->invitations()->where('email', $email)->delete();

			return $team->invitations()->create([
				'email' => $email,
				'role' => $data['role'] ?? Team::ROLE_MEMBER,
				'token' => hash('sha256', $plainToken),
				'invited_by' => $request->user()->getKey(),
				'expires_at' => now()->addDays(self::EXPIRES_IN_DAYS),
			]);
		});

		Mail::to($email)->send(new TeamInvitationMail($team, $request->user()->name, $plainToken));

		return response()->json($invitation, 201);
	}

	#[OA\Delete(path: "/api/v1/teams/{team}/invitations/{invitation}", summary: "Cancel an invitation", security: [["sanctum" => []]], tags: ["Team Invitations"], parameters: [new OA\Parameter(name: "team", in: "path", required: true, schema: new OA\Schema(type: "string")), new OA\Parameter(name: "invitation", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 204, description: "Invitation canceled"), new OA\Response(response: 404, description: "Invitation not found")])]
	public function destroy(Team $team, TeamInvitation $invitation)
	{
		Gate::authorize('manageMembers', $team);
		abort_unless($invitation->team_id === $team->id, 404);

		$invitation->delete();

		return response()->json(null, 204);
	}

	#[OA\Post(path: "/api/v1/team-invitations/accept", summary: "Accept a team invitation", security: [["sanctum" => []]], tags: ["Team Invitations"], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["token"], properties: [new OA\Property(property: "token", type: "string")])), responses: [new OA\Response(response: 200, description: "Team joined"), new OA\Response(response: 422, description: "Invalid or expired invitation", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function accept(Request $request)
	{
		$data = $request->validate(['token' => ['required', 'string']]);
		$user = $request->user();

		$invitation = TeamInvitation::where('token', hash('sha256', $data['token']))->first();

		if (!$invitation || $invitation->isExpired() || Str::lower($user->email) !== $invitation->email) {
			throw ValidationException::withMessages(['token' => 'This invitation is invalid or has expired.']);
		}

		DB::transaction(function () use ($invitation, $user) {
			$team = $invitation->team;

			if (!$team->hasMember($user)) {
				$team->users()->attach($user->getKey(), ['role' => $invitation->role]);
			}

			$invitation->delete();
		});

		return response()->json($invitation->team->load('users:id,name'));
	}
}
