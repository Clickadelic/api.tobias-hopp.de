<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements MustVerifyEmail
{
	/** @use HasFactory<UserFactory> */
	use HasApiTokens, HasFactory, HasRoles, HasUuids, Notifiable;

	public $incrementing = false;

	protected $keyType = 'string';

	protected string $guard_name = 'web';

	/**
	 * The attributes that are mass assignable.
	 *
	 * @var list<string>
	 */
	protected $fillable = [
		'name',
		'email',
		'password',
		'profile_image'
	];

	/**
	 * The attributes that should be hidden for serialization.
	 *
	 * @var list<string>
	 */
	protected $hidden = [
		'password',
		'remember_token',
		'social_links',
		'pending_email',
		'pending_email_token',
	];

	public function teams(): BelongsToMany
	{
		return $this->belongsToMany(Team::class)->withPivot('role')->withTimestamps();
	}

	/**
	 * Send a password reset notification to the user.
	 */
	public function sendPasswordResetNotification($token, $appUrl = null): void
	{
		$this->notify(new ResetPasswordNotification($token, $appUrl));
	}

	/**
	 * Get the attributes that should be cast.
	 *
	 * @return array<string, string>
	 */
	protected function casts(): array
	{
		return [
			'email_verified_at' => 'datetime',
			'password' => 'hashed',
			'social_links' => 'array',
		];
	}

	public function profileImage(): MorphOne
	{
		return $this->morphOne(Media::class, 'mediable');
	}

	public function quotes(): HasMany
	{
		return $this->hasMany(Quote::class);
	}
}
