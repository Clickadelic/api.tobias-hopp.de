<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Card extends Model
{
	use HasFactory, HasUuids;

	protected $fillable = [
		'board_list_id',
		'title',
		'description',
		'position',
	];

	public function boardList(): BelongsTo
	{
		return $this->belongsTo(BoardList::class);
	}
}
