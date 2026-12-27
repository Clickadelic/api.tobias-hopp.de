<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Board;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class PinnedBoardController extends Controller
{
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

    public function show(Request $request)
    {
        return response()->json(['board_id' => $request->user()->pinned_board_id]);
    }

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
