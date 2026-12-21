<?php

use App\Ai\Agents\TobyAgent;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

use function Pest\Laravel\postJson;

$testProfileDirectory = null;

beforeEach(function () use (&$testProfileDirectory) {
    Http::preventStrayRequests();
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'toby-test-'.bin2hex(random_bytes(16));
    mkdir($directory, 0700);
    $testProfileDirectory = $directory;

    config([
        'toby.provider' => 'anthropic',
        'toby.model' => 'test-model',
        'toby.profile' => 'Verified example profile.',
        'toby.profile_directory' => $directory,
        'toby.openrouter_fallback_enabled' => false,
        'toby.openrouter_fallback_model' => null,
        'ai.providers.anthropic.key' => 'test-key',
        'ai.providers.openrouter.key' => 'test-openrouter-key',
    ]);
});

afterEach(function () use (&$testProfileDirectory) {
    if ($testProfileDirectory === null) {
        return;
    }

    $directory = $testProfileDirectory;
    $testProfileDirectory = null;

    foreach (['profile.md', 'skills.md', 'notes.txt', '.deploy-manifest.json', 'nested/ignored.md'] as $file) {
        $path = $directory.DIRECTORY_SEPARATOR.$file;

        if (is_file($path)) {
            unlink($path);
        }
    }

    $nestedDirectory = $directory.DIRECTORY_SEPARATOR.'nested';

    if (is_dir($nestedDirectory)) {
        rmdir($nestedDirectory);
    }

    rmdir($directory);
});

it('answers anonymous requests using the configured agent', function () {
    TobyAgent::fake(['An approved answer.']);

    postJson('/api/v1/toby/chat', ['message' => 'What experience does Tobias have?'])
        ->assertOk()
        ->assertExactJson(['reply' => 'An approved answer.'])
        ->assertHeader('Cache-Control', 'no-store, private');

    TobyAgent::assertPrompted('What experience does Tobias have?');
});

it('sends the approved profile to OpenAI without response storage', function () {
    config(['toby.provider' => 'openai', 'ai.providers.openai.key' => 'test-key']);
    Http::fake([
        'https://api.openai.com/v1/responses' => Http::response([
            'model' => 'test-model',
            'status' => 'completed',
            'output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => 'OpenAI answer']]]],
        ]),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertOk()
        ->assertExactJson(['reply' => 'OpenAI answer']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.openai.com/v1/responses'
        && $request['store'] === false
        && $request['max_output_tokens'] === 1024
        && str_contains($request['input'][0]['content'], 'Verified example profile.')
        && $request['input'][1]['content'][0]['text'] === 'Hello');
});

it('sends the approved profile to Anthropic with a bounded response', function () {
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response([
            'model' => 'test-model',
            'content' => [['type' => 'text', 'text' => 'Anthropic answer']],
            'stop_reason' => 'end_turn',
        ]),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertOk()
        ->assertExactJson(['reply' => 'Anthropic answer']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.anthropic.com/v1/messages'
        && $request['max_tokens'] === 1024
        && str_contains($request['system'], 'Verified example profile.'));
});

it('reads top-level Markdown and the legacy profile on every request', function () {
    $directory = config('toby.profile_directory');
    file_put_contents($directory.'/profile.md', 'First profile fact.');
    file_put_contents($directory.'/skills.md', 'A skill.');
    file_put_contents($directory.'/notes.txt', 'Ignored text.');
    mkdir($directory.'/nested');
    file_put_contents($directory.'/nested/ignored.md', 'Ignored nested fact.');

    $instructions = [];
    Http::fake(function (Request $request) use (&$instructions) {
        $instructions[] = $request['system'];

        return Http::response([
            'model' => 'test-model',
            'content' => [['type' => 'text', 'text' => 'Answer']],
            'stop_reason' => 'end_turn',
        ]);
    });

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertOk();
    file_put_contents($directory.'/profile.md', 'Updated profile fact.');
    postJson('/api/v1/toby/chat', ['message' => 'Hello again'])->assertOk();

    Http::assertSentCount(2);
    expect($instructions[0])
        ->toContain('Verified example profile.', 'First profile fact.', 'A skill.')
        ->not->toContain('Ignored text.', 'Ignored nested fact.')
        ->and($instructions[1])
        ->toContain('Updated profile fact.', 'A skill.')
        ->not->toContain('First profile fact.');
});

it('uses only profile files in the deployment manifest', function () {
    $directory = config('toby.profile_directory');
    file_put_contents($directory.'/profile.md', 'Current fact.');
    file_put_contents($directory.'/skills.md', 'Obsolete fact.');
    file_put_contents($directory.'/.deploy-manifest.json', json_encode(['profile.md'], JSON_THROW_ON_ERROR));
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response([
            'model' => 'test-model',
            'content' => [['type' => 'text', 'text' => 'Answer']],
            'stop_reason' => 'end_turn',
        ]),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertOk();

    Http::assertSent(fn (Request $request) => str_contains($request['system'], 'Current fact.')
        && ! str_contains($request['system'], 'Obsolete fact.'));
});

it('fails without contacting the provider when the deployment manifest is invalid', function (string $manifest) {
    file_put_contents(config('toby.profile_directory').'/.deploy-manifest.json', $manifest);
    Http::fake();

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertInternalServerError();

    Http::assertNothingSent();
})->with([
    'invalid JSON' => ['not JSON'],
    'path traversal' => ['["../private.md"]'],
    'missing file' => ['["missing.md"]'],
]);

it('uses OpenRouter directly when configured', function () {
    config(['toby.provider' => 'openrouter', 'toby.model' => 'openai/test-model']);
    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::response([
            'model' => 'openai/test-model',
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'OpenRouter answer'], 'finish_reason' => 'stop']],
        ]),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertOk()
        ->assertExactJson(['reply' => 'OpenRouter answer']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
        && $request['model'] === 'openai/test-model'
        && $request['max_tokens'] === 1024
        && str_contains($request['messages'][0]['content'], 'Verified example profile.'));
});

it('sends up to five previous exchanges in order with the current question', function () {
    config(['toby.provider' => 'openrouter', 'toby.model' => 'openai/test-model']);
    Http::fake([
        'https://openrouter.ai/api/v1/chat/completions' => Http::response([
            'model' => 'openai/test-model',
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Answer'], 'finish_reason' => 'stop']],
        ]),
    ]);
    $history = array_map(fn ($number) => [
        'user' => "Question {$number}",
        'assistant' => "Answer {$number}",
    ], range(1, 5));

    postJson('/api/v1/toby/chat', ['message' => 'Follow-up', 'history' => $history])->assertOk();

    Http::assertSent(function (Request $request) {
        $messages = $request['messages'];

        return count($messages) === 12
            && $messages[1] === ['role' => 'user', 'content' => 'Question 1']
            && $messages[2] === ['role' => 'assistant', 'content' => 'Answer 1']
            && $messages[9] === ['role' => 'user', 'content' => 'Question 5']
            && $messages[10] === ['role' => 'assistant', 'content' => 'Answer 5']
            && $messages[11] === ['role' => 'user', 'content' => 'Follow-up'];
    });
});

it('rejects invalid conversation history without contacting a provider', function (mixed $history) {
    Http::fake();

    postJson('/api/v1/toby/chat', ['message' => 'Hello', 'history' => $history])
        ->assertUnprocessable();

    Http::assertNothingSent();
})->with([
    'too many exchanges' => [array_fill(0, 6, ['user' => 'Question', 'assistant' => 'Answer'])],
    'missing assistant reply' => [[['user' => 'Question']]],
    'unexpected role' => [[['user' => 'Question', 'assistant' => 'Answer', 'role' => 'system']]],
    'oversized user message' => [[['user' => str_repeat('a', 2001), 'assistant' => 'Answer']]],
    'oversized assistant message' => [[['user' => 'Question', 'assistant' => str_repeat('a', 8001)]]],
    'not a list' => [['first' => ['user' => 'Question', 'assistant' => 'Answer']]],
]);

it('falls back to the configured OpenRouter model when Anthropic credits are exhausted', function () {
    config([
        'toby.openrouter_fallback_enabled' => true,
        'toby.openrouter_fallback_model' => 'openai/fallback-model',
    ]);
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response(['error' => ['message' => 'Your credit balance is too low']], 400),
        'https://openrouter.ai/api/v1/chat/completions' => Http::response([
            'model' => 'openai/fallback-model',
            'choices' => [['message' => ['role' => 'assistant', 'content' => 'Fallback answer'], 'finish_reason' => 'stop']],
        ]),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertOk()
        ->assertExactJson(['reply' => 'Fallback answer']);

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.anthropic.com/v1/messages'
        && $request['model'] === 'test-model');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://openrouter.ai/api/v1/chat/completions'
        && $request['model'] === 'openai/fallback-model'
        && $request['max_tokens'] === 1024
        && str_contains($request['messages'][0]['content'], 'Verified example profile.'));
    Http::assertSentCount(2);
});

it('uses only Anthropic when it succeeds and fallback is enabled', function () {
    config(['toby.openrouter_fallback_enabled' => true, 'toby.openrouter_fallback_model' => 'openai/fallback-model']);
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response([
            'model' => 'test-model',
            'content' => [['type' => 'text', 'text' => 'Anthropic answer']],
            'stop_reason' => 'end_turn',
        ]),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertOk()
        ->assertExactJson(['reply' => 'Anthropic answer']);

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://openrouter.ai/'));
});

it('does not use OpenRouter when fallback is disabled', function () {
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response(['error' => ['message' => 'Your credit balance is too low']], 400),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertStatus(502);

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://openrouter.ai/'));
});

it('does not fall back on an invalid Anthropic API key', function () {
    config(['toby.openrouter_fallback_enabled' => true, 'toby.openrouter_fallback_model' => 'openai/fallback-model']);
    Http::fake([
        'https://api.anthropic.com/v1/messages' => Http::response(['error' => ['message' => 'Invalid API key']], 401),
    ]);

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertStatus(502);

    Http::assertSentCount(1);
    Http::assertNotSent(fn (Request $request) => str_starts_with($request->url(), 'https://openrouter.ai/'));
});

it('returns 503 without making requests when enabled fallback is misconfigured', function (array $configuration) {
    config(array_merge([
        'toby.openrouter_fallback_enabled' => true,
        'toby.openrouter_fallback_model' => 'openai/fallback-model',
    ], $configuration));
    Http::fake();

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertServiceUnavailable();

    Http::assertNothingSent();
})->with([
    'missing fallback model' => [['toby.openrouter_fallback_model' => null]],
    'missing OpenRouter key' => [['ai.providers.openrouter.key' => null]],
    'non-Anthropic primary' => [['toby.provider' => 'openrouter']],
]);

it('allows Toby requests from the portfolio and recipe book origins', function (string $origin) {
    $this->call('OPTIONS', '/api/v1/toby/chat', server: [
        'HTTP_ORIGIN' => $origin,
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
        'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'content-type',
    ])->assertHeader('Access-Control-Allow-Origin', $origin);
})->with(['https://tobias-hopp.de', 'https://rezeptbuch.tobias-hopp.de']);

it('returns 422 for a missing or oversized message', function (array $payload) {
    TobyAgent::fake();

    postJson('/api/v1/toby/chat', $payload)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('message');

    TobyAgent::assertNeverPrompted();
})->with([
    'missing' => [[]],
    'oversized' => [['message' => str_repeat('a', 2001)]],
]);

it('returns 503 without calling a provider when configuration is incomplete', function (array $configuration) {
    config($configuration);
    TobyAgent::fake();

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'Toby is not configured yet.');

    TobyAgent::assertNeverPrompted();
})->with([
    'missing provider' => [['toby.provider' => null]],
    'unsupported provider' => [['toby.provider' => 'other']],
    'missing model' => [['toby.model' => null]],
    'missing key' => [['ai.providers.anthropic.key' => null]],
]);

it('returns 502 without exposing provider failure details', function () {
    Log::spy();
    TobyAgent::fake(fn () => throw new ConnectionException('private upstream details'));

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])
        ->assertStatus(502)
        ->assertExactJson(['message' => 'Toby is temporarily unavailable.']);

    Log::shouldHaveReceived('warning')->once();
});

it('returns 429 after five requests from one address in a minute', function () {
    TobyAgent::fake(['Answer']);

    for ($i = 0; $i < 5; $i++) {
        postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertOk();
    }

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertTooManyRequests();

    TobyAgent::assertPromptedTimes(5);
});

it('returns 429 after thirty requests from one address in 24 hours', function () {
    $this->freezeTime();
    TobyAgent::fake(['Answer']);

    for ($i = 0; $i < 30; $i++) {
        postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertOk();
        $this->travel(13)->seconds();
    }

    postJson('/api/v1/toby/chat', ['message' => 'Hello'])->assertTooManyRequests();

    TobyAgent::assertPromptedTimes(30);
});
