<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Board extends Model
{
	use HasFactory, HasUuids;

	protected $fillable = [
		'workspace_id',
		'name',
		'description',
		'position',
	];

	public function workspace(): BelongsTo
	{
		return $this->belongsTo(Workspace::class, 'workspace_id', 'uuid');
	}

	public function lists(): HasMany
	{
		return $this->hasMany(BoardList::class);
	}
}
