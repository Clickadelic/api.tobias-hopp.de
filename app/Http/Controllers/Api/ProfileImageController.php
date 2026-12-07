<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\Media;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileImageController extends Controller
{
    #[OA\Post(
        path: '/api/v1/me/profile-image',
        summary: 'Upload or replace the current user profile image',
        security: [['sanctum' => []]],
        tags: ['User'],
        requestBody: new OA\RequestBody(required: true, content: new OA\MediaType(
            mediaType: 'multipart/form-data',
            schema: new OA\Schema(required: ['image'], properties: [
                new OA\Property(property: 'image', type: 'string', format: 'binary', description: 'JPEG, PNG or WebP, up to 2 MB'),
            ])
        )),
        responses: [
            new OA\Response(response: 200, description: 'Updated user', content: new OA\JsonContent(ref: '#/components/schemas/User')),
            new OA\Response(response: 401, description: 'Unauthenticated'),
            new OA\Response(response: 403, description: 'Email not verified'),
            new OA\Response(response: 422, description: 'Invalid image'),
        ]
    )]
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);
        $file = $validated['image'];
        $disk = Storage::disk('public');
        $path = $disk->putFile('profile-images', $file);

        if ($path === false) {
            throw new \RuntimeException('The profile image could not be stored.');
        }

        try {
            $oldImages = DB::transaction(function () use ($request, $file, $path) {
                $user = User::query()->whereKey($request->user()->getKey())->lockForUpdate()->firstOrFail();
                $oldImages = $user->profileImage()->get();
                $user->profileImage()->delete();
                $user->profileImage()->create([
                    'name' => 'Profile image',
                    'file_name' => basename($path),
                    'mime_type' => $file->getMimeType(),
                    'path' => $path,
                    'disk' => 'public',
                    'size' => $file->getSize(),
                ]);

                return $oldImages;
            });
        } catch (\Throwable $exception) {
            if (! $disk->delete($path)) {
                report(new \RuntimeException('Could not remove a profile image after a failed upload.'));
            }
            throw $exception;
        }

        foreach ($oldImages as $oldImage) {
            if (! Storage::disk($oldImage->disk)->delete($oldImage->path)) {
                throw new \RuntimeException('The new profile image was saved, but the previous file could not be removed.');
            }
        }

        return response()->json((new UserResource($request->user()->load('profileImage')))->resolve($request));
    }

    #[OA\Get(
        path: '/api/v1/profile-images/{media}',
        summary: 'View a public profile image',
        tags: ['User'],
        parameters: [new OA\Parameter(name: 'media', in: 'path', required: true, schema: new OA\Schema(type: 'integer'))],
        responses: [
            new OA\Response(response: 200, description: 'Profile image'),
            new OA\Response(response: 404, description: 'Image not found'),
        ]
    )]
    public function show(Media $media): StreamedResponse
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        abort_unless(
            $media->mediable_type === (new User)->getMorphClass()
            && $media->disk === 'public'
            && str_starts_with($media->path, 'profile-images/')
            && $media->mediable()->exists()
            && $disk->exists($media->path),
            404
        );

        return $disk->response($media->path, null, [
            'Content-Type' => $media->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }
}
