<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Http\Request;
use App\Http\Requests\StoreCategoryRequest;
use App\Http\Requests\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\Concerns\GeneratesSlug;
use OpenApi\Attributes as OA;

#[OA\Tag(name: "Categories", description: "Category administration")]
class CategoryController extends Controller
{
	use HasFactory, HasUuids, GeneratesSlug;
	#[OA\Get(path: "/api/v1/categories", summary: "List categories", security: [["sanctum" => []]], tags: ["Categories"], parameters: [new OA\Parameter(name: "per_page", in: "query", schema: new OA\Schema(type: "integer", minimum: 1, maximum: 50))], responses: [new OA\Response(response: 200, description: "Paginated categories")])]
	public function index(Request $request)
	{

		$perPage = min(max((int) $request->query('per_page', 10), 1), 50);
		$categories = Category::query()
			->latest()
			->paginate($perPage)
			->withQueryString();

		return response()->json($categories);
	}

	#[OA\Get(path: "/api/v1/categories/{category}", summary: "Get a category", security: [["sanctum" => []]], tags: ["Categories"], parameters: [new OA\Parameter(name: "category", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 200, description: "Category", content: new OA\JsonContent(ref: "#/components/schemas/Category")), new OA\Response(response: 404, description: "Category not found")])]
	public function show(Category $category)
	{
		return response()->json($category);
	}

	#[OA\Post(path: "/api/v1/categories", summary: "Create a category", security: [["sanctum" => []]], tags: ["Categories"], requestBody: new OA\RequestBody(required: true, content: new OA\JsonContent(required: ["name", "type"], properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "type", type: "string", maxLength: 255)])), responses: [new OA\Response(response: 201, description: "Category created", content: new OA\JsonContent(ref: "#/components/schemas/Category")), new OA\Response(response: 422, description: "Validation error", content: new OA\JsonContent(ref: "#/components/schemas/ValidationError"))])]
	public function store(StoreCategoryRequest $request)
	{
		$category = Category::create($request->validated());

		return response()->json($category, 201);
	}

	#[OA\Patch(path: "/api/v1/categories/{category}", summary: "Update a category", security: [["sanctum" => []]], tags: ["Categories"], parameters: [new OA\Parameter(name: "category", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], requestBody: new OA\RequestBody(content: new OA\JsonContent(properties: [new OA\Property(property: "name", type: "string", maxLength: 255), new OA\Property(property: "type", type: "string", maxLength: 255)])), responses: [new OA\Response(response: 200, description: "Category updated")])]
	public function update(UpdateCategoryRequest $request, Category $category)
	{
		$category->update($request->validated());

		return response()->json($category);
	}

	#[OA\Delete(path: "/api/v1/categories/{category}", summary: "Delete a category", security: [["sanctum" => []]], tags: ["Categories"], parameters: [new OA\Parameter(name: "category", in: "path", required: true, schema: new OA\Schema(type: "string", format: "uuid"))], responses: [new OA\Response(response: 204, description: "Category deleted")])]
	public function destroy(Category $category)
	{
		$category->delete();

		return response()->json(null, 204);
	}
}

