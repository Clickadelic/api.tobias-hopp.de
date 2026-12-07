<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use Illuminate\Contracts\View\View;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

class PendingEmailController extends Controller
{
    #[OA\Post(
        path: '/api/v1/me/email-change',
        summary: 'Request confirmation of a new email address',
        description: 'The current email stays active until the new address is confirmed. A new request replaces the previous confirmation link.',
        security: [['sanctum' => []]],
        tags: ['User'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['email', 'current_password'],
            properties: [
                new OA\Property(property: 'email', type: 'string', format: 'email', maxLength: 255),
                new OA\Property(property: 'current_password', type: 'string', format: 'password'),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Confirmation sent', content: new OA\JsonContent(ref: '#/components/schemas/OwnUserProfile')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Email not verified'),
            new OA\Response(response: 422, description: 'Invalid email or password'),
            new OA\Response(response: 429, description: 'Too many requests'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->getKey())],
            'current_password' => ['required', 'string'],
        ]);

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Das aktuelle Passwort ist falsch.']);
        }
        if (strcasecmp($validated['email'], $user->email) === 0) {
            throw ValidationException::withMessages(['email' => 'Bitte gib eine andere E-Mail-Adresse ein.']);
        }

        $token = Str::random(64);
        $user->pending_email = $validated['email'];
        $user->pending_email_token = hash('sha256', $token.'|'.$user->password);
        $user->save();

        $url = URL::temporarySignedRoute('profile.email.confirm', now()->addHour(), [
            'user' => $user->getKey(),
            'token' => $token,
        ]);
        Notification::route('mail', $user->pending_email)->notify(new ConfirmEmailChange($url));

        return response()->json((new UserResource($user->load('profileImage')))->resolve($request));
    }

    public function confirm(Request $request, User $user, string $token): JsonResponse|View
    {
        try {
            $user = DB::transaction(function () use ($user, $token) {
                $user = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                abort_unless($user->pending_email && $user->pending_email_token
                    && hash_equals($user->pending_email_token, hash('sha256', $token.'|'.$user->password)), 403);
                abort_if(User::query()->where('email', $user->pending_email)->whereKeyNot($user->getKey())->exists(), 409, 'This email address is no longer available.');
                $user->email = $user->pending_email;
                $user->pending_email = null;
                $user->pending_email_token = null;
                $user->email_verified_at = now();
                $user->save();

                return $user;
            });
        } catch (UniqueConstraintViolationException) {
            abort(409, 'This email address is no longer available.');
        }

        if ($request->wantsJson()) {
            return response()->json(['message' => 'Email address changed and verified.']);
        }

        return view('auth.email-verified', ['user' => $user, 'alreadyVerified' => false]);
    }
}
