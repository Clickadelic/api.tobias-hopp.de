<?php

namespace App\Http\Controllers\Api;

use App\Services\Dashboard\DashboardSettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use OpenApi\Attributes as OA;

class DashboardSettingsController
{
    #[OA\Get(
        path: '/api/auth/registration',
        summary: 'Get the public registration status',
        tags: ['User'],
        responses: [
            new OA\Response(response: 200, description: 'Registration status', content: new OA\JsonContent(
                properties: [new OA\Property(property: 'registration_enabled', type: 'boolean')]
            )),
        ]
    )]
    #[OA\Get(
        path: '/api/v1/dashboard-settings/registration',
        summary: 'Get the registration setting (admin)',
        security: [['sanctum' => []]],
        tags: ['Dashboard Settings'],
        responses: [
            new OA\Response(response: 200, description: 'Registration setting', content: new OA\JsonContent(
                properties: [new OA\Property(property: 'registration_enabled', type: 'boolean')]
            )),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Not an admin or email not verified'),
        ]
    )]
    public function show(DashboardSettingsService $settings): JsonResponse
    {
        return response()->json([
            'registration_enabled' => $settings->get('registration_enabled', true),
        ]);
    }

    #[OA\Patch(
        path: '/api/v1/dashboard-settings/registration',
        summary: 'Update the registration setting (admin)',
        security: [['sanctum' => []]],
        tags: ['Dashboard Settings'],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(
            required: ['registration_enabled'],
            properties: [new OA\Property(property: 'registration_enabled', type: 'boolean')]
        )),
        responses: [
            new OA\Response(response: 200, description: 'Updated registration setting', content: new OA\JsonContent(
                properties: [new OA\Property(property: 'registration_enabled', type: 'boolean')]
            )),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Not an admin or email not verified'),
            new OA\Response(response: 422, description: 'Invalid setting value'),
        ]
    )]
    public function update(Request $request, DashboardSettingsService $settings): JsonResponse
    {
        $request->validate(['registration_enabled' => ['required', 'boolean']]);
        $settings->set('registration_enabled', $request->boolean('registration_enabled'));

        return response()->json([
            'registration_enabled' => $settings->get('registration_enabled', true),
        ]);
    }
}
