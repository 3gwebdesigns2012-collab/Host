<?php

namespace App\Support;

/** Human-readable guidance for PHP file-upload errors across profile and workspace uploads. */
class UploadErrorMessage
{
    public static function describe(int $code): string
    {
        return match ($code) {
            UPLOAD_ERR_INI_SIZE => 'The uploaded file exceeds the server upload limit ('.ini_get('upload_max_filesize').'). Please choose a smaller file.',
            UPLOAD_ERR_FORM_SIZE => 'The uploaded file exceeds the form maximum size limit.',
            UPLOAD_ERR_PARTIAL => 'The upload was interrupted before finishing. Please check your connection and try again.',
            UPLOAD_ERR_NO_FILE => 'No file was uploaded.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server temporary upload folder is missing. Please contact support.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the uploaded file. Please contact support.',
            UPLOAD_ERR_EXTENSION => 'A server PHP extension blocked the file upload.',
            default => 'The file could not be uploaded. Please try again with a supported format.',
        };
    }
}
