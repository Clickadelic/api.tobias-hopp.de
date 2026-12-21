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

class TobyChatController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => ['required', 'string', 'max:2000'],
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

        try {
            $response = TobyAgent::make()->prompt(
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
