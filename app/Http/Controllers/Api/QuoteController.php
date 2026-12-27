<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    private const QUOTE_FIELDS = ['id', 'text', 'author', 'created_at', 'updated_at'];

    public function handle(Request $request): JsonResponse
    {
        return response()->json(['handle' => $request->user()->quote_handle]);
    }

    public function updateHandle(Request $request): JsonResponse
    {
        $data = $request->validate([
            'handle' => [
                'required', 'string', 'min:3', 'max:50',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('users', 'quote_handle')->ignore($request->user()->getKey()),
            ],
        ]);

        $user = $request->user();
        $user->quote_handle = $data['handle'];
        try {
            $user->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['handle' => 'This public quote handle is already in use.']);
        }

        return response()->json(['handle' => $user->quote_handle]);
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->quotes()->latest()->get(self::QUOTE_FIELDS));
    }

    public function show(Request $request, string $quote): JsonResponse
    {
        return response()->json($request->user()->quotes()->findOrFail($quote, self::QUOTE_FIELDS));
    }

    public function store(Request $request): JsonResponse
    {
        if ($request->user()->quote_handle === null) {
            throw ValidationException::withMessages(['handle' => 'Choose a public quote handle first.']);
        }

        $data = $request->validate([
            'text' => ['required', 'string', 'max:5000'],
            'author' => ['nullable', 'string', 'max:255'],
        ]);
        $data['author'] ??= null;

        $quote = $request->user()->quotes()->create($data);

        return response()->json($quote->only(self::QUOTE_FIELDS), 201);
    }

    public function update(Request $request, string $quote): JsonResponse
    {
        $quote = $request->user()->quotes()->findOrFail($quote);
        $data = $request->validate([
            'text' => ['sometimes', 'required', 'string', 'max:5000'],
            'author' => ['sometimes', 'nullable', 'string', 'max:255'],
        ]);
        $quote->update($data);

        return response()->json($quote->only(self::QUOTE_FIELDS));
    }

    public function destroy(Request $request, string $quote): JsonResponse
    {
        $request->user()->quotes()->findOrFail($quote)->delete();

        return response()->json(null, 204);
    }

    public function publicIndex(Request $request, string $handle): JsonResponse
    {
        $user = User::query()->where('quote_handle', $handle)->firstOrFail();
        $perPage = min(max((int) $request->query('per_page', 10), 1), 50);

        $quotes = $user->quotes()->latest()->orderByDesc('id')
            ->paginate($perPage, self::QUOTE_FIELDS)
            ->withQueryString();

        return response()->json($quotes);
    }

    public function random(string $handle): JsonResponse
    {
        $user = User::query()->where('quote_handle', $handle)->firstOrFail();

        return response()->json($user->quotes()->inRandomOrder()->firstOrFail(self::QUOTE_FIELDS));
    }
}
