<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

#[OA\Schema(
    schema: 'SocialLink',
    required: ['name', 'url'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 100),
        new OA\Property(property: 'url', type: 'string', format: 'uri', maxLength: 2048, description: 'HTTP or HTTPS URL'),
    ]
)]
#[OA\Schema(
    schema: 'OwnUserProfile',
    allOf: [
        new OA\Schema(ref: '#/components/schemas/User'),
        new OA\Schema(properties: [
            new OA\Property(property: 'social_links', type: 'array', items: new OA\Items(ref: '#/components/schemas/SocialLink')),
            new OA\Property(property: 'pending_email', type: 'string', format: 'email', nullable: true),
        ]),
    ]
)]
class ProfileController extends Controller
{
    #[OA\Patch(
        path: '/api/v1/me',
        summary: 'Update the current user name and social links',
        security: [['sanctum' => []]],
        tags: ['User'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['name', 'social_links'],
            properties: [
                new OA\Property(property: 'name', type: 'string', maxLength: 255),
                new OA\Property(property: 'social_links', type: 'array', maxItems: 20, items: new OA\Items(ref: '#/components/schemas/SocialLink')),
            ]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Updated profile', content: new OA\JsonContent(ref: '#/components/schemas/OwnUserProfile')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Email not verified'),
            new OA\Response(response: 422, description: 'Invalid profile'),
        ]
    )]
    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'social_links' => ['present', 'array', 'max:20'],
            'social_links.*' => ['required', 'array:name,url'],
            'social_links.*.name' => ['required', 'string', 'max:100'],
            'social_links.*.url' => ['required', 'url:http,https', 'max:2048'],
        ]);

        $user = $request->user();
        $user->name = $validated['name'];
        $user->social_links = array_values($validated['social_links']);
        $user->save();

        return response()->json((new UserResource($user->load('profileImage')))->resolve($request));
    }
}
