<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Board;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Pinned Board", description: "Board discovery and pinned-board preferences")]
class PinnedBoardController extends Controller
{
    #[OA\Get(path: "/api/v1/boards", summary: "List accessible boards", security: [["sanctum" => []]], tags: ["Pinned Board"], responses: [
        new OA\Response(response: 200, description: "Accessible boards"),
        new OA\Response(response: 401, description: "Unauthenticated"),
    ])]
    public function index(Request $request)
    {
        $boards = Board::query()
            ->whereHas('workspace', fn ($query) => $query->whereIn('team_id', $request->user()->teams()->select('teams.id')))
            ->with('workspace:uuid,name,slug')
            ->select('id', 'workspace_id', 'name')
            ->orderBy('name')
            ->get();

        return response()->json(['data' => $boards]);
    }

    #[OA\Get(path: "/api/v1/me/pinned-board", summary: "Get the pinned board", security: [["sanctum" => []]], tags: ["Pinned Board"], responses: [
        new OA\Response(response: 200, description: "Pinned board ID", content: new OA\JsonContent(properties: [new OA\Property(property: "board_id", type: "string", format: "uuid", nullable: true)])),
        new OA\Response(response: 401, description: "Unauthenticated"),
    ])]
    public function show(Request $request)
    {
        return response()->json(['board_id' => $request->user()->pinned_board_id]);
    }

    #[OA\Put(path: "/api/v1/me/pinned-board", summary: "Update the pinned board", security: [["sanctum" => []]], tags: ["Pinned Board"],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["board_id"], properties: [new OA\Property(property: "board_id", type: "string", format: "uuid", nullable: true)])),
        responses: [
            new OA\Response(response: 200, description: "Updated pinned board"),
            new OA\Response(response: 404, description: "Board not found or inaccessible"),
            new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError")),
        ]
    )]
    public function update(Request $request)
    {
        $data = $request->validate(['board_id' => ['present', 'nullable', 'uuid']]);

        if ($data['board_id'] !== null) {
            $board = Board::findOrFail($data['board_id']);
            abort_unless(Gate::forUser($request->user())->allows('view', $board), 404);
        }

        $user = $request->user();
        $user->pinned_board_id = $data['board_id'];
        $user->save();

        return response()->json(['board_id' => $user->pinned_board_id]);
    }
}
