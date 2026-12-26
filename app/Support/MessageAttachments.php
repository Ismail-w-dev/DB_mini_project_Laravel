<?php

namespace App\Support;

use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use ZipArchive;

final class MessageAttachments
{
    public const MAX_FILES = 3;

    public const MAX_FILE_KB = 2048;

    public const MAX_FILE_BYTES = 2 * 1024 * 1024;

    public const MAX_TOTAL_BYTES = 4 * 1024 * 1024;

    /** @var array<string, array{type: int, mime: string}> */
    private const IMAGE_TYPES = [
        'jpg' => ['type' => IMAGETYPE_JPEG, 'mime' => 'image/jpeg'],
        'jpeg' => ['type' => IMAGETYPE_JPEG, 'mime' => 'image/jpeg'],
        'png' => ['type' => IMAGETYPE_PNG, 'mime' => 'image/png'],
        'webp' => ['type' => IMAGETYPE_WEBP, 'mime' => 'image/webp'],
        'gif' => ['type' => IMAGETYPE_GIF, 'mime' => 'image/gif'],
    ];

    /** @var array<string, array{prefix: string, mime: string}> */
    private const OFFICE_ZIP_TYPES = [
        'docx' => [
            'prefix' => 'word/',
            'mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        ],
        'xlsx' => [
            'prefix' => 'xl/',
            'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ],
        'pptx' => [
            'prefix' => 'ppt/',
            'mime' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ],
    ];

    /** @var array<string, string> */
    private const OFFICE_OLE_TYPES = [
        'doc' => 'application/msword',
        'xls' => 'application/vnd.ms-excel',
        'ppt' => 'application/vnd.ms-powerpoint',
    ];

    /** @var array<string, string> */
    private const TEXT_TYPES = [
        'csv' => 'text/csv; charset=UTF-8',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    /**
     * @param  array<int, mixed>  $files
     * @return list<array{original_name: string, mime_type: string, size: int, is_image: bool, content: string}>
     */
    public static function validateFiles(array $files, string $field = 'attachments'): array
    {
        $uploaded = array_values(array_filter(
            $files,
            static fn (mixed $item): bool => $item instanceof UploadedFile,
        ));

        if ($uploaded === []) {
            return [];
        }

        if (count($uploaded) > self::MAX_FILES) {
            throw ValidationException::withMessages([
                $field => __('Vous pouvez joindre au maximum :max fichiers par message.', ['max' => self::MAX_FILES]),
            ]);
        }

        $validated = [];
        $totalBytes = 0;

        foreach ($uploaded as $file) {
            $item = self::validateSingleFile($file, $field);
            $totalBytes += $item['size'];

            if ($totalBytes > self::MAX_TOTAL_BYTES) {
                throw ValidationException::withMessages([
                    $field => __('La taille totale des pièces jointes ne doit pas dépasser 4 Mo.'),
                ]);
            }

            $validated[] = $item;
        }

        return $validated;
    }

    /**
     * @return array{id: int, name: string, mime_type: string, size: int, is_image: bool, url: string, preview_url: string|null}
     */
    public static function present(object $attachment, string $basePath): array
    {
        $id = (int) $attachment->id;
        $isImage = (bool) $attachment->is_image;
        $url = "{$basePath}/{$id}";

        return [
            'id' => $id,
            'name' => (string) $attachment->original_name,
            'mime_type' => (string) $attachment->mime_type,
            'size' => (int) $attachment->size,
            'is_image' => $isImage,
            'url' => $url,
            'preview_url' => $isImage ? "{$url}?inline=1" : null,
        ];
    }

    public static function serve(object $row, bool $inline = false): Response
    {
        $bytes = base64_decode((string) $row->content, true);
        abort_if($bytes === false, 500, __('Impossible de lire le fichier.'));

        $name = (string) $row->original_name;
        $asciiFallback = preg_replace('/[^A-Za-z0-9._-]/', '_', Str::ascii($name)) ?: 'piece-jointe';
        $encodedName = rawurlencode($name);
        $disposition = ($inline && (bool) $row->is_image) ? 'inline' : 'attachment';

        return response($bytes, 200, [
            'Content-Type' => (string) $row->mime_type,
            'Content-Disposition' => "{$disposition}; filename=\"{$asciiFallback}\"; filename*=UTF-8''{$encodedName}",
            'Content-Length' => (string) strlen($bytes),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * @return array{original_name: string, mime_type: string, size: int, is_image: bool, content: string}
     */
    private static function validateSingleFile(UploadedFile $file, string $field): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        $bytes = $path !== false ? @file_get_contents($path) : false;

        if ($bytes === false || $bytes === '') {
            throw ValidationException::withMessages([
                $field => __('Le fichier joint est invalide ou vide.'),
            ]);
        }

        $size = strlen($bytes);
        if ($size > self::MAX_FILE_BYTES) {
            throw ValidationException::withMessages([
                $field => __('Chaque pièce jointe ne doit pas dépasser 2 Mo.'),
            ]);
        }

        if (isset(self::IMAGE_TYPES[$extension])) {
            $meta = self::IMAGE_TYPES[$extension];
            $info = @getimagesizefromstring($bytes);
            if ($info === false || $info[2] !== $meta['type']) {
                throw ValidationException::withMessages([
                    $field => __('Image invalide. Formats acceptés : JPG, PNG, WebP ou GIF (2 Mo maximum).'),
                ]);
            }

            return [
                'original_name' => self::cleanFilename($file->getClientOriginalName(), "image.{$extension}"),
                'mime_type' => $meta['mime'],
                'size' => $size,
                'is_image' => true,
                'content' => base64_encode($bytes),
            ];
        }

        if ($extension === 'pdf') {
            if (! str_starts_with($bytes, '%PDF-')) {
                throw ValidationException::withMessages([
                    $field => __('Le fichier PDF joint est invalide.'),
                ]);
            }

            return self::documentResult($file, 'document.pdf', 'application/pdf', $bytes);
        }

        if (isset(self::OFFICE_ZIP_TYPES[$extension])) {
            $meta = self::OFFICE_ZIP_TYPES[$extension];
            if (! str_starts_with($bytes, "PK\x03\x04") || ! self::isValidOfficeZip($path, $meta['prefix'])) {
                throw ValidationException::withMessages([
                    $field => __('Format de fichier non autorisé ou invalide (images, PDF, Office, CSV ou TXT, 2 Mo max).'),
                ]);
            }

            return self::documentResult($file, "document.{$extension}", $meta['mime'], $bytes);
        }

        if (isset(self::OFFICE_OLE_TYPES[$extension])) {
            if (! str_starts_with($bytes, "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1")) {
                throw ValidationException::withMessages([
                    $field => __('Format de fichier non autorisé ou invalide (images, PDF, Office, CSV ou TXT, 2 Mo max).'),
                ]);
            }

            return self::documentResult($file, "document.{$extension}", self::OFFICE_OLE_TYPES[$extension], $bytes);
        }

        if (isset(self::TEXT_TYPES[$extension])) {
            if (str_contains($bytes, "\0") || ! mb_check_encoding($bytes, 'UTF-8')) {
                throw ValidationException::withMessages([
                    $field => __('Format de fichier non autorisé ou invalide (images, PDF, Office, CSV ou TXT, 2 Mo max).'),
                ]);
            }

            return self::documentResult($file, "document.{$extension}", self::TEXT_TYPES[$extension], $bytes);
        }

        throw ValidationException::withMessages([
            $field => __('Format de fichier non autorisé ou invalide (images, PDF, Office, CSV ou TXT, 2 Mo max).'),
        ]);
    }

    /**
     * @return array{original_name: string, mime_type: string, size: int, is_image: bool, content: string}
     */
    private static function documentResult(UploadedFile $file, string $fallback, string $mime, string $bytes): array
    {
        return [
            'original_name' => self::cleanFilename($file->getClientOriginalName(), $fallback),
            'mime_type' => $mime,
            'size' => strlen($bytes),
            'is_image' => false,
            'content' => base64_encode($bytes),
        ];
    }

    private static function isValidOfficeZip(string $path, string $requiredPrefix): bool
    {
        if (! class_exists(ZipArchive::class)) {
            return false;
        }

        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            return false;
        }

        $hasContentTypes = $zip->locateName('[Content_Types].xml') !== false;
        $hasPrefix = false;
        if ($hasContentTypes) {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $entry = $zip->getNameIndex($i);
                if (is_string($entry) && str_starts_with($entry, $requiredPrefix)) {
                    $hasPrefix = true;
                    break;
                }
            }
        }
        $zip->close();

        return $hasContentTypes && $hasPrefix;
    }

    private static function cleanFilename(string $original, string $fallback): string
    {
        $clean = trim(basename(str_replace('\\', '/', $original)));
        $clean = preg_replace('/[\x00-\x1F\x7F]+/', '', $clean) ?? '';

        return $clean !== '' ? mb_substr($clean, 0, 180) : $fallback;
    }
}
