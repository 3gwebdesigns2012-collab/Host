<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Uploads CMS cover and social images to same-origin public storage; no editor URL field is needed. */
final class SitePageMediaController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ]);
        $file = $data['image'];
        $extension = strtolower((string) ($file->guessExtension() ?: $file->extension()));
        abort_unless(in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true), 422, 'Upload a JPG, PNG or WebP image.');

        $filename = Str::lower((string) Str::uuid()).'.'.$extension;
        $path = $file->storeAs('content-media', $filename, 'public');
        abort_if(! $path, 500, 'The image could not be saved.');

        return response()->json([
            'path' => $path,
            'url' => '/storage/'.$path,
            'mime_type' => (string) $file->getMimeType(),
        ], 201);
    }

    /** Remove an uploaded CMS image only when no public page or post still references it. */
    public function destroy(Request $request)
    {
        $data = $request->validate(['url' => ['required', 'string', 'max:500']]);
        $url = (string) $data['url'];
        abort_unless(preg_match('#^/storage/content-media/[a-z0-9-]+\.(?:jpg|jpeg|png|webp)$#i', $url) === 1, 422, 'This is not a CMS upload.');
        $references = \Illuminate\Support\Facades\DB::table('site_pages')
            ->where('image_url', $url)->orWhere('seo_image_url', $url)->orWhere('content', 'like', '%'.$url.'%')->exists();
        abort_if($references, 409, 'This image is still used by a page or blog post.');
        $path = substr($url, strlen('/storage/'));
        Storage::disk('public')->delete($path);
        return response()->json(['deleted' => true]);
    }
}
