<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Http\Controllers;

use App\Models\EditorSetting;
use App\Services\ImageWatermarkService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Part 30: Self-Hosted TinyMCE Direct File & Image Upload Endpoints (upload-button only, zero URL paste).
 */
class EditorUploadController extends Controller
{
    public function uploadImage(Request $request, ImageWatermarkService $watermark): JsonResponse
    {
        $cfg = EditorSetting::current();
        if (! $cfg->allow_image_upload) {
            return response()->json(['error' => 'Image uploads are currently disabled by administrator.'], 403);
        }

        $safeImagePool = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif'];
        $configured = array_filter(array_map('trim', explode(',', strtolower((string) $cfg->allowed_image_mimes))));
        $allowed = array_values(array_intersect($configured, $safeImagePool)) ?: ['jpg', 'jpeg', 'png', 'webp', 'gif'];
        $mimes = implode(',', $allowed);
        $maxKb = max(128, (int) $cfg->max_upload_kb);

        $request->validate([
            'file' => "required|file|mimes:{$mimes}|max:{$maxKb}",
        ]);

        $file = $request->file('file');
        $dir = public_path('uploads/editor/images');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $clientExt = strtolower((string) ($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg'));
        $ext = in_array($clientExt, $allowed, true) ? $clientExt : $allowed[0];
        $name = 'ed-img-'.date('YmdHis').'-'.Str::lower(Str::random(6)).'.'.$ext;
        $file->move($dir, $name);
        $abs = $dir.'/'.$name;

        if ($cfg->watermark_uploaded_images && in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $watermark->stampBottomLeftLogo($abs);
        }

        return response()->json([
            'location' => '/uploads/editor/images/'.$name,
            'filename' => $name,
        ]);
    }

    public function uploadFile(Request $request): JsonResponse
    {
        $cfg = EditorSetting::current();
        if (! $cfg->allow_file_upload) {
            return response()->json(['error' => 'Document uploads are currently disabled by administrator.'], 403);
        }

        $safeFilePool = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv', 'txt', 'ppt', 'pptx', 'rtf', 'odt', 'ods', 'zip'];
        $configured = array_filter(array_map('trim', explode(',', strtolower((string) $cfg->allowed_file_mimes))));
        $allowed = array_values(array_intersect($configured, $safeFilePool)) ?: ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'csv'];
        $mimes = implode(',', $allowed);
        $maxKb = max(128, (int) $cfg->max_upload_kb);

        $request->validate([
            'file' => "required|file|mimes:{$mimes}|max:{$maxKb}",
        ]);

        $file = $request->file('file');
        $dir = public_path('uploads/editor/files');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $clientExt = strtolower((string) ($file->getClientOriginalExtension() ?: 'pdf'));
        $ext = in_array($clientExt, $allowed, true) ? $clientExt : $allowed[0];
        $name = 'ed-doc-'.date('YmdHis').'-'.Str::lower(Str::random(6)).'.'.$ext;
        $origName = $file->getClientOriginalName();
        $file->move($dir, $name);

        return response()->json([
            'location' => '/uploads/editor/files/'.$name,
            'filename' => $name,
            'title' => $origName,
        ]);
    }
}
