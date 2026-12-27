<?php

namespace App\Models;

use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use HasFactory, HasUuids;

    protected $fillable = ['text', 'author'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
