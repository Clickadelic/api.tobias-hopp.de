<?php

namespace App\Policies;

use App\Models\Board;
use App\Models\User;

class BoardPolicy
{
	public function view(User $user, Board $board): bool
	{
		return $board->workspace->team->hasMember($user);
	}

	public function update(User $user, Board $board): bool
	{
		return $this->view($user, $board);
	}

	public function delete(User $user, Board $board): bool
	{
		return $board->workspace->team->isOwnedBy($user);
	}
}
