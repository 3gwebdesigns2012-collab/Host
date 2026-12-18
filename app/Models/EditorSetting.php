<?php
/*
 * This WebApp is developed, maintained and operated by Mr. James Ngugi Kaburu,
 * A Developer, Economist, Certified Fraud Examiner and Entrepreneur.
 * Contact him on WhatsApp or call +254710496209.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EditorSetting extends Model
{
    protected $fillable = [
        'slug', 'mode', 'script_path', 'skin', 'default_height_px', 'toolbar_preset',
        'custom_toolbar', 'plugins', 'allow_image_upload', 'allow_file_upload',
        'allow_external_urls', 'max_upload_kb', 'allowed_image_mimes',
        'allowed_file_mimes', 'watermark_uploaded_images',
    ];

    protected $casts = [
        'default_height_px' => 'integer',
        'allow_image_upload' => 'boolean',
        'allow_file_upload' => 'boolean',
        'allow_external_urls' => 'boolean',
        'max_upload_kb' => 'integer',
        'watermark_uploaded_images' => 'boolean',
    ];

    public static function current(): self
    {
        return self::query()->firstOrCreate(['slug' => 'default'], [
            'mode' => 'self_hosted',
            'script_path' => '/vendor/tinymce/tinymce.min.js',
            'skin' => 'oxide',
            'default_height_px' => 360,
            'toolbar_preset' => 'standard',
            'plugins' => 'lists link image table code wordcount autolink',
            'allow_image_upload' => true,
            'allow_file_upload' => true,
            'allow_external_urls' => false,
            'max_upload_kb' => 5120,
            'allowed_image_mimes' => 'jpg,jpeg,png,webp,gif',
            'allowed_file_mimes' => 'pdf,doc,docx,xls,xlsx,csv',
            'watermark_uploaded_images' => true,
        ]);
    }

    public function resolvedToolbar(): string
    {
        if (trim((string) $this->custom_toolbar) !== '') {
            return trim((string) $this->custom_toolbar);
        }

        return match ($this->toolbar_preset) {
            'minimal' => 'bold italic underline | bullist numlist | removeformat',
            'full' => 'undo redo | blocks fontfamily fontsize | bold italic underline strikethrough | forecolor backcolor | alignleft aligncenter alignright | bullist numlist outdent indent | table image link | code wordcount removeformat',
            default => 'undo redo | blocks | bold italic underline | alignleft aligncenter alignright | bullist numlist | table image link | removeformat',
        };
    }
}
