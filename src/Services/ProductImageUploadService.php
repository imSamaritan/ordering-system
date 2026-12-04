<?php

declare(strict_types=1);

namespace App\Services;

use Psr\Http\Message\UploadedFileInterface;

final class ProductImageUploadService
{
    public const MAX_FILE_SIZE_BYTES = 5 * 1024 * 1024; // 5 MB
    public const MAX_DIMENSION_PX = 6000;

    /** @var array<string, string> */
    public const ALLOWED_MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /** @var array<int, string> */
    private const ALLOWED_IMAGETYPE_MIMES = [
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_WEBP => 'image/webp',
        IMAGETYPE_GIF => 'image/gif',
    ];

    private readonly string $uploadDir;
    private readonly string $publicRelativePrefix;

    public function __construct(
        string $uploadDir,
        string $publicRelativePrefix = 'assets/images/products'
    ) {
        $this->uploadDir = rtrim($uploadDir, '/\\');
        $this->publicRelativePrefix = trim($publicRelativePrefix, '/');
    }

    /**
     * @return array{
     *   ok: bool,
     *   status: int,
     *   message: string,
     *   errors?: array<string, string>,
     *   image_path?: string,
     *   filename?: string,
     *   mime_type?: string,
     *   size?: int,
     *   width?: int,
     *   height?: int
     * }
     */
    public function upload(UploadedFileInterface $file, ?string $nameHint = null): array
    {
        $uploadError = $file->getError();
        if ($uploadError !== UPLOAD_ERR_OK) {
            return $this->uploadErrorResponse($uploadError);
        }

        $reportedSize = $file->getSize();
        if ($reportedSize !== null && $reportedSize > self::MAX_FILE_SIZE_BYTES) {
            return $this->validationError('Image file size must not exceed 5 MB.');
        }

        try {
            $stream = $file->getStream();
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $bytes = $stream->getContents();
        } catch (\Throwable) {
            return [
                'ok' => false,
                'status' => 422,
                'message' => 'Could not read the uploaded image file.',
                'errors' => ['image' => 'Could not read the uploaded image file.'],
            ];
        }

        $actualSize = strlen($bytes);
        if ($actualSize === 0) {
            return $this->validationError('Uploaded image file is empty.');
        }
        if ($actualSize > self::MAX_FILE_SIZE_BYTES) {
            return $this->validationError('Image file size must not exceed 5 MB.');
        }

        $imageInfo = @getimagesizefromstring($bytes);
        if ($imageInfo === false) {
            return $this->validationError('File is not a valid image. Allowed formats: PNG, JPG, WebP, or GIF.');
        }

        $width = (int) $imageInfo[0];
        $height = (int) $imageInfo[1];
        $imageType = (int) $imageInfo[2];

        if ($width < 1 || $height < 1) {
            return $this->validationError('Uploaded image has invalid dimensions.');
        }
        if ($width > self::MAX_DIMENSION_PX || $height > self::MAX_DIMENSION_PX) {
            return $this->validationError(
                sprintf('Image dimensions must not exceed %dx%d pixels.', self::MAX_DIMENSION_PX, self::MAX_DIMENSION_PX)
            );
        }

        $detectedMime = self::ALLOWED_IMAGETYPE_MIMES[$imageType] ?? null;
        if ($detectedMime === null) {
            return $this->validationError('Unsupported image format. Please upload a PNG, JPG, WebP, or GIF image.');
        }

        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $finfoMime = $finfo->buffer($bytes);
            if (is_string($finfoMime) && $finfoMime !== '' && $finfoMime !== $detectedMime) {
                if (!($detectedMime === 'image/jpeg' && $finfoMime === 'image/jpg')) {
                    return $this->validationError('Image content does not match a supported image format.');
                }
            }
        }

        $extension = self::ALLOWED_MIME_EXTENSIONS[$detectedMime];

        if (!is_dir($this->uploadDir) && !@mkdir($this->uploadDir, 0755, true) && !is_dir($this->uploadDir)) {
            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Product image storage directory is not writable.',
            ];
        }

        $filename = $this->generateUniqueFilename($nameHint, $file->getClientFilename(), $extension);
        $targetPath = $this->uploadDir . DIRECTORY_SEPARATOR . $filename;

        $written = @file_put_contents($targetPath, $bytes, LOCK_EX);
        if ($written === false || $written !== $actualSize) {
            if (is_file($targetPath)) {
                @unlink($targetPath);
            }

            return [
                'ok' => false,
                'status' => 500,
                'message' => 'Failed to save uploaded image to disk.',
            ];
        }

        @chmod($targetPath, 0644);

        $relativePath = $this->publicRelativePrefix !== ''
            ? $this->publicRelativePrefix . '/' . $filename
            : $filename;

        return [
            'ok' => true,
            'status' => 201,
            'message' => 'Product image uploaded successfully.',
            'image_path' => $relativePath,
            'filename' => $filename,
            'mime_type' => $detectedMime,
            'size' => $actualSize,
            'width' => $width,
            'height' => $height,
        ];
    }

    private function generateUniqueFilename(?string $nameHint, ?string $clientFilename, string $extension): string
    {
        $rawBase = trim((string) ($nameHint ?? ''));
        if ($rawBase === '' && $clientFilename !== null && trim($clientFilename) !== '') {
            $rawBase = (string) pathinfo($clientFilename, PATHINFO_FILENAME);
        }

        $slug = InventoryService::slugify($rawBase);
        if ($slug === '') {
            $slug = 'product';
        }
        $slug = trim(substr($slug, 0, 40), '-');
        if ($slug === '') {
            $slug = 'product';
        }

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $suffix = bin2hex(random_bytes(4));
            $candidate = "{$slug}-{$suffix}.{$extension}";
            if (!file_exists($this->uploadDir . DIRECTORY_SEPARATOR . $candidate)) {
                return $candidate;
            }
        }

        return $slug . '-' . bin2hex(random_bytes(6)) . '.' . $extension;
    }

    /**
     * @return array{ok: false, status: int, message: string, errors: array<string, string>}
     */
    private function validationError(string $message): array
    {
        return [
            'ok' => false,
            'status' => 422,
            'message' => $message,
            'errors' => ['image' => $message],
        ];
    }

    /**
     * @return array{ok: false, status: int, message: string, errors: array<string, string>}
     */
    private function uploadErrorResponse(int $errorCode): array
    {
        $message = match ($errorCode) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Image file size must not exceed 5 MB.',
            UPLOAD_ERR_PARTIAL => 'The image was only partially uploaded. Please try again.',
            UPLOAD_ERR_NO_FILE => 'Please select an image file to upload.',
            default => 'Failed to receive the uploaded image. Please try again.',
        };

        return $this->validationError($message);
    }
}
