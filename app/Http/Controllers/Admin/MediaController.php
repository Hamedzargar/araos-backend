<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MediaUpload;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class MediaController extends Controller
{
    /**
     * General upload endpoint. Stores the file as an unattached Media record
     * and returns its id so the frontend can attach it to an entity later.
     */
    public function upload(Request $request): JsonResponse
    {
        $this->authorize('upload', Media::class);

        $request->validate([
            'file' => ['required', 'file', 'max:102400'],
        ]);

        $file = $request->file('file');

        $mediaUpload = MediaUpload::create();
        $media = $mediaUpload->addMedia($file)->toMediaCollection('uploads');
        $mediaUpload->deletePreservingMedia();

        return response()->json([
            'message' => 'فایل آپلود شد',
            'media' => [
                'id' => $media->getKey(),
                'url' => $media->getUrl(),
                'file_name' => $media->file_name,
                'mime_type' => $media->mime_type,
                'size' => $media->size,
            ],
        ], 201);
    }

    /**
     * Delete an unattached (or any) media record.
     */
    public function destroy(Media $media): JsonResponse
    {
        $this->authorize('delete', $media);

        $media->delete();

        return response()->json(['message' => 'فایل حذف شد']);
    }
}
