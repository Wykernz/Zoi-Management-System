<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class UploadController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $diskName = (string) config('filesystems.default', 's3');

        if (app()->isProduction() && in_array($diskName, ['local', 'public'], true)) {
            Log::error('uploads.ephemeral_disk_blocked', ['disk' => $diskName]);

            return response()->json([
                'message' => 'Cloud file storage is not configured for production uploads.',
            ], 503);
        }

        $validated = $request->validate([
            'file' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'folder' => ['nullable', Rule::in(['products', 'payments', 'expenses'])],
        ], [
            'file.max' => 'Uploaded image must not exceed 10 MB.',
        ]);

        $folder = $validated['folder'] ?? 'products';
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = "{$folder}/{$filename}";

        $disk = Storage::disk($diskName);

        $disk->putFileAs($folder, $file, $filename, 'public');

        $url = $disk->url($path);

        return response()->json([
            'path' => $path,
            'url' => $url,
            'disk' => $diskName,
        ], 201);
    }
}
