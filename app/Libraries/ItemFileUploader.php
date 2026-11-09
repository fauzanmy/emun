<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Models\ItemFileModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use RuntimeException;
use Throwable;

class ItemFileUploader
{
    private const MAX_FILE_SIZE = 104857600; // 100 MiB

    /**
     * MIME types accepted by Emun.
     *
     * The extension and storage category are determined from the detected
     * MIME type, never from the client-supplied filename.
     */
    private const MIME_TYPES = [
        // Images
        'image/jpeg' => ['extension' => 'jpg', 'category' => 'images'],
        'image/png'  => ['extension' => 'png', 'category' => 'images'],
        'image/gif'  => ['extension' => 'gif', 'category' => 'images'],
        'image/webp' => ['extension' => 'webp', 'category' => 'images'],

        // PDF
        'application/pdf' => ['extension' => 'pdf', 'category' => 'pdf'],

        // Archives
        'application/zip' => ['extension' => 'zip', 'category' => 'archives'],

        // Documents
        'text/plain' => ['extension' => 'txt', 'category' => 'documents'],
        'text/csv'   => ['extension' => 'csv', 'category' => 'documents'],
        'application/rtf' => ['extension' => 'rtf', 'category' => 'documents'],
        'text/rtf'        => ['extension' => 'rtf', 'category' => 'documents'],

        'application/vnd.openxmlformats-officedocument.wordprocessingml.document'
            => ['extension' => 'docx', 'category' => 'documents'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
            => ['extension' => 'xlsx', 'category' => 'documents'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation'
            => ['extension' => 'pptx', 'category' => 'documents'],

        'application/msword' => ['extension' => 'doc', 'category' => 'documents'],
        'application/vnd.ms-excel' => ['extension' => 'xls', 'category' => 'documents'],
        'application/vnd.ms-powerpoint' => ['extension' => 'ppt', 'category' => 'documents'],

        'application/vnd.oasis.opendocument.text'
            => ['extension' => 'odt', 'category' => 'documents'],
        'application/vnd.oasis.opendocument.spreadsheet'
            => ['extension' => 'ods', 'category' => 'documents'],
        'application/vnd.oasis.opendocument.presentation'
            => ['extension' => 'odp', 'category' => 'documents'],

        // Audio
        'audio/mpeg' => ['extension' => 'mp3', 'category' => 'other'],
        'audio/ogg'  => ['extension' => 'ogg', 'category' => 'other'],
        'audio/wav'  => ['extension' => 'wav', 'category' => 'other'],

        // Video
        'video/mp4'  => ['extension' => 'mp4', 'category' => 'other'],
        'video/webm' => ['extension' => 'webm', 'category' => 'other'],
    ];

    private const IMAGE_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private ItemFileModel $fileModel;

    private ThumbnailGenerator $thumbnailGenerator;

    public function __construct()
    {
        $this->fileModel = new ItemFileModel();
        $this->thumbnailGenerator = new ThumbnailGenerator();
    }

    /**
     * Process and store one uploaded file.
     *
     * Supported kinds:
     * - original
     * - preview
     * - attachment
     *
     * Thumbnail records are generated automatically for supported images.
     *
     * @return array{file_id: int, path: string, mime_type: string, extension: string}
     */
    public function upload(
        int $itemId,
        UploadedFile $file,
        string $kind,
        bool $isPrimary = false
    ): array {
        if (! in_array($kind, ['original', 'preview', 'attachment'], true)) {
            throw new RuntimeException('Invalid file kind.');
        }

        $mimeType = $this->getMimeType($file);
        $fileSize = (int) $file->getSize();

        if (
            $kind === 'preview'
            && ! in_array($mimeType, self::IMAGE_MIME_TYPES, true)
        ) {
            throw new RuntimeException(
                'Cover images must be JPEG, PNG, or WebP.'
            );
        }

        $fileInfo = self::MIME_TYPES[$mimeType];
        $extension = $fileInfo['extension'];
        $category = $fileInfo['category'];

        $originalName = $this->sanitizeFilename($file->getClientName());

        $datePath = date('Y/m');
        $relativeDirectory = $category . '/' . $datePath;
        $destination = WRITEPATH . 'uploads/' . $relativeDirectory;

        $this->ensureDirectory($destination);

        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $fullPath = $destination . '/' . $storedName;
        $relativePath = $relativeDirectory . '/' . $storedName;

        $moved = false;

        $fileId = null;

        try {
            $file->move($destination, $storedName);
            $moved = true;

            if (! is_file($fullPath) || ! is_readable($fullPath)) {
                throw new RuntimeException('Failed to store uploaded file.');
            }

            $checksum = hash_file('sha256', $fullPath);

            if (! is_string($checksum)) {
                throw new RuntimeException('Unable to calculate file checksum.');
            }

            $fileId = $this->fileModel->insert([
                'item_id'       => $itemId,
                'kind'          => $kind,
                'original_name' => $originalName,
                'stored_name'   => $storedName,
                'is_primary'    => $isPrimary,
                'disk'          => 'local',
                'path'          => $relativePath,
                'mime_type'     => $mimeType,
                'extension'     => $extension,
                'file_size'     => (int) filesize($fullPath),
                'checksum'      => $checksum,
            ]);

            if ($fileId === false) {
                throw new RuntimeException(
                    'Failed to save file record: '
                    . json_encode($this->fileModel->errors())
                );
            }

            $fileId = (int) $fileId;

            // A newly uploaded cover replaces the previous manual cover.
            if ($kind === 'preview') {
                $this->removePreviousFiles(
                    $itemId,
                    'preview',
                    (int) $fileId
                );

                // Remove the previous cover thumbnail even if the new
                // thumbnail cannot be generated.
                $this->removePreviousThumbnails(
                    $itemId,
                    'Cover Thumbnail - ',
                    0
                );
            }

            // Generate thumbnails only for supported raster formats.
            // GIF is deliberately excluded to avoid silently flattening
            // an animated image into a static thumbnail.
            if (in_array($mimeType, self::IMAGE_MIME_TYPES, true)) {
                if ($kind === 'preview') {
                    $this->generateThumbnail(
                        $itemId,
                        $originalName,
                        $fullPath,
                        $relativeDirectory,
                        'Cover Thumbnail - '
                    );
                } elseif ($kind === 'original') {
                    $this->generatePrimaryOriginalThumbnail($itemId);
                }
            }

            return [
                'file_id'   => (int) $fileId,
                'path'      => $relativePath,
                'mime_type' => $mimeType,
                'extension' => $extension,
            ];
        } catch (Throwable $e) {
            if ($fileId !== null) {
                $this->fileModel->delete($fileId);
            }

            if ($moved && is_file($fullPath)) {
                @unlink($fullPath);
            }

            throw $e;
        }
    }

    /**
     * Generate a thumbnail for the current primary original file.
     */
    private function generatePrimaryOriginalThumbnail(int $itemId): void
    {
        $sourceFile = $this->fileModel
            ->where('item_id', $itemId)
            ->where('kind', 'original')
            ->orderBy('is_primary', 'DESC')
            ->orderBy('id', 'ASC')
            ->first();

        if ($sourceFile === null) {
            return;
        }

        if (! in_array($sourceFile['mime_type'], self::IMAGE_MIME_TYPES, true)) {
            return;
        }

        $sourcePath = WRITEPATH . 'uploads/' . $sourceFile['path'];
        $relativeDirectory = dirname($sourceFile['path']);

        $this->generateThumbnail(
            $itemId,
            $sourceFile['original_name'],
            $sourcePath,
            $relativeDirectory,
            'Thumbnail - '
        );
    }

    /**
     * Generate and register a thumbnail.
     *
     * Thumbnail failure does not invalidate the original upload.
     */
    private function generateThumbnail(
        int $itemId,
        string $originalName,
        string $sourcePath,
        string $relativeDirectory,
        string $namePrefix
    ): void {
        $generatedPath = null;

        try {
            $thumbnailDirectory = $relativeDirectory . '/thumbnails';

            $generated = $this->thumbnailGenerator->generate(
                $sourcePath,
                WRITEPATH . 'uploads/' . $thumbnailDirectory
            );

            if ($generated === null) {
                return;
            }

            $generatedPath = $generated['full_path'];
            $checksum = hash_file('sha256', $generatedPath);

            if (! is_string($checksum)) {
                @unlink($generatedPath);
                return;
            }

            $thumbnailId = $this->fileModel->insert([
                'item_id'       => $itemId,
                'kind'          => 'thumbnail',
                'original_name' => $namePrefix . $originalName,
                'stored_name'   => $generated['stored_name'],
                'is_primary'    => false,
                'disk'          => 'local',
                'path'          => $thumbnailDirectory . '/' . $generated['stored_name'],
                'mime_type'     => $generated['mime_type'],
                'extension'     => $generated['extension'],
                'file_size'     => $generated['file_size'],
                'checksum'      => $checksum,
            ]);

            if ($thumbnailId === false) {
                @unlink($generatedPath);

                log_message(
                    'warning',
                    'Failed to save thumbnail record for item {itemId}.',
                    ['itemId' => $itemId]
                );

                return;
            }

            // Replace only thumbnails belonging to the same source kind.
            $this->removePreviousThumbnails(
                $itemId,
                $namePrefix,
                (int) $thumbnailId
            );
        } catch (Throwable $e) {
            if ($generatedPath !== null && is_file($generatedPath)) {
                @unlink($generatedPath);
            }

            log_message(
                'warning',
                'Thumbnail generation failed for item {itemId}: {message}',
                [
                    'itemId'  => $itemId,
                    'message' => $e->getMessage(),
                ]
            );
        }
    }

    private function removePreviousFiles(
        int $itemId,
        string $kind,
        int $exceptId
    ): void {
        $files = $this->fileModel
            ->where('item_id', $itemId)
            ->where('kind', $kind)
            ->where('id !=', $exceptId)
            ->findAll();

        $this->deleteRecordsAndFiles($files);
    }

    private function removePreviousThumbnails(
        int $itemId,
        string $namePrefix,
        int $exceptId
    ): void {
        $files = $this->fileModel
            ->where('item_id', $itemId)
            ->where('kind', 'thumbnail')
            ->like('original_name', $namePrefix, 'after')
            ->where('id !=', $exceptId)
            ->findAll();

        $this->deleteRecordsAndFiles($files);
    }

    /**
     * Remove database records and their corresponding physical files.
     *
     * @param array<int, array<string, mixed>> $files
     */
    private function deleteRecordsAndFiles(array $files): void
    {
        foreach ($files as $file) {
            $fullPath = WRITEPATH . 'uploads/' . $file['path'];

            if (! $this->fileModel->delete($file['id'])) {
                continue;
            }

            if (is_file($fullPath) && ! @unlink($fullPath)) {
                log_message(
                    'error',
                    'Failed to delete stored file: {path}',
                    ['path' => $fullPath]
                );
            }
        }
    }

    private function detectMimeType(string $path): ?string
    {
        if (! function_exists('finfo_open')) {
            return null;
        }

        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return null;
        }

        try {
            $mimeType = finfo_file($finfo, $path);

            if (! is_string($mimeType) || $mimeType === '') {
                return null;
            }

            return strtolower(trim($mimeType));
        } finally {
            finfo_close($finfo);
        }
    }

    private function sanitizeFilename(string $filename): string
    {
        $filename = str_replace('\\', '/', $filename);
        $filename = basename($filename);

        $filename = preg_replace(
            '/[\x00-\x1F\x7F]/',
            '',
            $filename
        ) ?? '';

        $filename = trim($filename);

        return $filename !== '' ? $filename : 'file';
    }

    private function ensureDirectory(string $directory): void
    {
        if (
            ! is_dir($directory)
            && ! mkdir($directory, 0755, true)
            && ! is_dir($directory)
        ) {
            throw new RuntimeException('Unable to create upload directory.');
        }

        if (! is_writable($directory)) {
            throw new RuntimeException('Upload directory is not writable.');
        }
    }

    /**
     * Check whether a MIME type can be used for preview or thumbnail files.
     */
    public function isImageMimeType(string $mimeType): bool
    {
        return in_array($mimeType, self::IMAGE_MIME_TYPES, true);
    }

    /**
     * Delete a file record and its physical file.
     *
     * Deleting a manual cover also removes its generated cover thumbnail.
     */
    public function deleteFile(int $fileId): bool
    {
        $file = $this->fileModel->find($fileId);

        if ($file === null) {
            return false;
        }

        if ($file['kind'] === 'preview') {
            $thumbnails = $this->fileModel
                ->where('item_id', $file['item_id'])
                ->where('kind', 'thumbnail')
                ->like('original_name', 'Cover Thumbnail -', 'after')
                ->findAll();

            $this->deleteRecordsAndFiles($thumbnails);
        }

        $fullPath = WRITEPATH . 'uploads/' . $file['path'];

        if (! $this->fileModel->delete($fileId)) {
            return false;
        }

        if (is_file($fullPath) && ! @unlink($fullPath)) {
            log_message(
                'error',
                'Failed to delete stored file: {path}',
                ['path' => $fullPath]
            );
        }

        return true;
    }

    /**
     * Detect and validate the MIME type of an uploaded file.
     */
    public function getMimeType(UploadedFile $file): string
    {
        if (
            ! $file->isValid()
            || $file->hasMoved()
            || $file->getError() !== UPLOAD_ERR_OK
        ) {
            throw new RuntimeException('Invalid uploaded file.');
        }

        $fileSize = $file->getSize();

        if ($fileSize <= 0 || $fileSize > self::MAX_FILE_SIZE) {
            throw new RuntimeException('Invalid file size.');
        }

        $temporaryPath = $file->getTempName();

        if (! is_file($temporaryPath) || ! is_readable($temporaryPath)) {
            throw new RuntimeException('Uploaded file is unavailable.');
        }

        $mimeType = $this->detectMimeType($temporaryPath);

        if ($mimeType === null || ! isset(self::MIME_TYPES[$mimeType])) {
            throw new RuntimeException('This file type is not allowed.');
        }

        return $mimeType;
    }

    /**
     * Remove the current manual cover and its generated thumbnail.
     */
    public function removeManualCover(int $itemId): void
    {
        $covers = $this->fileModel
            ->where('item_id', $itemId)
            ->where('kind', 'preview')
            ->findAll();

        $thumbnails = $this->fileModel
            ->where('item_id', $itemId)
            ->where('kind', 'thumbnail')
            ->like('original_name', 'Cover Thumbnail -', 'after')
            ->findAll();

        $this->deleteRecordsAndFiles(array_merge($covers, $thumbnails));
    } 
}