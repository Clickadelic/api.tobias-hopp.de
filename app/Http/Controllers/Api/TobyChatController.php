<?php

namespace App\Http\Controllers\Api;

use App\Ai\Agents\TobyAgent;
use App\Http\Controllers\Controller;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Exceptions\AiException;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\UserMessage;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Toby AI", description: "Conversational endpoint for Toby")]
class TobyChatController extends Controller
{
    #[OA\Post(
        path: "/api/v1/toby/chat",
        summary: "Send a message to Toby",
        tags: ["Toby AI"],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["message"], properties: [
            new OA\Property(property: "message", type: "string", maxLength: 2000),
            new OA\Property(property: "history", type: "array", maxItems: 5, items: new OA\Items(type: "object", properties: [
                new OA\Property(property: "user", type: "string", maxLength: 2000),
                new OA\Property(property: "assistant", type: "string", maxLength: 8000),
            ])),
        ])),
        responses: [
            new OA\Response(response: 200, description: "Toby reply", content: new OA\JsonContent(properties: [new OA\Property(property: "reply", type: "string")])),
            new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError")),
            new OA\Response(response: 502, description: "AI provider unavailable"),
            new OA\Response(response: 503, description: "Toby is not configured"),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
            'history' => ['sometimes', 'array', 'list', 'max:5'],
            'history.*' => ['required', 'array:user,assistant'],
            'history.*.user' => ['required', 'string', 'max:2000'],
            'history.*.assistant' => ['required', 'string', 'max:8000'],
        ]);

        $provider = config('toby.provider');
        $model = config('toby.model');

        if (! in_array($provider, ['anthropic', 'openai', 'openrouter'], true)
            || blank($model)
            || blank(config("ai.providers.{$provider}.key"))) {
            return response()->json(['message' => 'Toby is not configured yet.'], 503);
        }

        $providers = $provider;
        if (config('toby.openrouter_fallback_enabled')) {
            $fallbackModel = config('toby.openrouter_fallback_model');

            if ($provider !== 'anthropic'
                || blank($fallbackModel)
                || blank(config('ai.providers.openrouter.key'))) {
                return response()->json(['message' => 'Toby is not configured yet.'], 503);
            }

            $providers = ['anthropic' => $model, 'openrouter' => $fallbackModel];
            $model = null;
        }

        $messages = [];

        foreach ($data['history'] ?? [] as $exchange) {
            $messages[] = new UserMessage($exchange['user']);
            $messages[] = new AssistantMessage($exchange['assistant']);
        }

        try {
            $response = TobyAgent::make()->withMessages($messages)->prompt(
                $data['message'],
                provider: $providers,
                model: $model,
                timeout: 30,
            );
        } catch (AiException|ConnectionException|RequestException $exception) {
            Log::warning('Toby AI provider request failed.', ['exception_type' => $exception::class]);

            return response()->json(['message' => 'Toby is temporarily unavailable.'], 502);
        }

        return response()->json(['reply' => $response->text])
            ->header('Cache-Control', 'no-store');
    }
}
