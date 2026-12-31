<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Quotes", description: "Public and private quote collections")]
class QuoteController extends Controller
{
    private const QUOTE_FIELDS = ['id', 'text', 'author', 'created_at', 'updated_at'];

    #[OA\Get(path: "/api/v1/me/quote-handle", summary: "Get your quote handle", security: [["sanctum" => []]], tags: ["Quotes"], responses: [new OA\Response(response: 200, description: "Quote handle"), new OA\Response(response: 401, description: "Unauthenticated")])]
    public function handle(Request $request): JsonResponse
    {
        return response()->json(['handle' => $request->user()->quote_handle]);
    }

    #[OA\Put(path: "/api/v1/me/quote-handle", summary: "Set or change your quote handle", security: [["sanctum" => []]], tags: ["Quotes"],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["handle"], properties: [new OA\Property(property: "handle", type: "string", minLength: 3, maxLength: 50, pattern: "^[a-z0-9]+(?:-[a-z0-9]+)*$")])),
        responses: [new OA\Response(response: 200, description: "Updated handle"), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))]
    )]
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

    #[OA\Get(path: "/api/v1/me/quotes", summary: "List your quotes", security: [["sanctum" => []]], tags: ["Quotes"], responses: [new OA\Response(response: 200, description: "Quotes")])]
    public function index(Request $request): JsonResponse
    {
        return response()->json($request->user()->quotes()->latest()->get(self::QUOTE_FIELDS));
    }

    #[OA\Get(path: "/api/v1/me/quotes/{quote}", summary: "Get one of your quotes", security: [["sanctum" => []]], tags: ["Quotes"], parameters: [new OA\Parameter(name: "quote", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 200, description: "Quote"), new OA\Response(response: 404, description: "Quote not found")])]
    public function show(Request $request, string $quote): JsonResponse
    {
        return response()->json($request->user()->quotes()->findOrFail($quote, self::QUOTE_FIELDS));
    }

    #[OA\Post(path: "/api/v1/me/quotes", summary: "Create a quote", security: [["sanctum" => []]], tags: ["Quotes"],
        requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["text"], properties: [new OA\Property(property: "text", type: "string", maxLength: 5000), new OA\Property(property: "author", type: "string", maxLength: 255, nullable: true)])),
        responses: [new OA\Response(response: 201, description: "Quote created", content: new OA\JsonContent(ref: "#/components/schemas/Quote")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))]
    )]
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

    #[OA\Patch(path: "/api/v1/me/quotes/{quote}", summary: "Update a quote", security: [["sanctum" => []]], tags: ["Quotes"], parameters: [new OA\Parameter(name: "quote", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))],
        requestBody: new OA\RequestBody(content: new OA\JsonContent(properties: [new OA\Property(property: "text", type: "string", maxLength: 5000), new OA\Property(property: "author", type: "string", maxLength: 255, nullable: true)])),
        responses: [new OA\Response(response: 200, description: "Quote updated"), new OA\Response(response: 404, description: "Quote not found")]
    )]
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

    #[OA\Delete(path: "/api/v1/me/quotes/{quote}", summary: "Delete a quote", security: [["sanctum" => []]], tags: ["Quotes"], parameters: [new OA\Parameter(name: "quote", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 204, description: "Quote deleted"), new OA\Response(response: 404, description: "Quote not found")])]
    public function destroy(Request $request, string $quote): JsonResponse
    {
        $request->user()->quotes()->findOrFail($quote)->delete();

        return response()->json(null, 204);
    }

    #[OA\Get(path: "/api/v1/quotes/{handle}", summary: "List public quotes", tags: ["Quotes"], parameters: [new OA\Parameter(name: "handle", in: "path", required: true, schema: new OA\Schema(type: "string")), new OA\Parameter(name: "per_page", in: "query", schema: new OA\Schema(type: "integer", minimum: 1, maximum: 50))], responses: [new OA\Response(response: 200, description: "Paginated quotes"), new OA\Response(response: 404, description: "Handle not found")])]
    public function publicIndex(Request $request, string $handle): JsonResponse
    {
        $user = User::query()->where('quote_handle', $handle)->firstOrFail();
        $perPage = min(max((int) $request->query('per_page', 10), 1), 50);

        $quotes = $user->quotes()->latest()->orderByDesc('id')
            ->paginate($perPage, self::QUOTE_FIELDS)
            ->withQueryString();

        return response()->json($quotes);
    }

    #[OA\Get(path: "/api/v1/quotes/{handle}/random", summary: "Get a random public quote", tags: ["Quotes"], parameters: [new OA\Parameter(name: "handle", in: "path", required: true, schema: new OA\Schema(type: "string"))], responses: [new OA\Response(response: 200, description: "Random quote", content: new OA\JsonContent(ref: "#/components/schemas/Quote")), new OA\Response(response: 404, description: "Handle or quote not found")])]
    public function random(string $handle): JsonResponse
    {
        $user = User::query()->where('quote_handle', $handle)->firstOrFail();

        return response()->json($user->quotes()->inRandomOrder()->firstOrFail(self::QUOTE_FIELDS));
    }
}
