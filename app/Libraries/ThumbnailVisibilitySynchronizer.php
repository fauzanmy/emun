<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Storage\StorageManager;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use League\Flysystem\Visibility;
use RuntimeException;
use Throwable;

class ThumbnailVisibilitySynchronizer
{
    private StorageManager $storageManager;
    private ItemModel $itemModel;
    private CollectionModel $collectionModel;
    private ItemFileModel $fileModel;
    private PublicThumbnailPath $publicPath;

    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    public function __construct(
        ?StorageManager $storageManager = null,
        ?PublicThumbnailPath $publicPath = null
    ) {
        $this->storageManager = $storageManager ?? service('storage');
        $this->itemModel = new ItemModel();
        $this->collectionModel = new CollectionModel();
        $this->fileModel = new ItemFileModel();
        $this->publicPath = $publicPath ?? new PublicThumbnailPath();
    }

    /**
     * Synchronize all active image variants for one item with the public directory.
     * Public files are grouped into YYYY/MM directories.
     */
    public function sync(int $itemId): bool
    {
        $directory = rtrim(FCPATH, DIRECTORY_SEPARATOR)
            . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'thumbnails';

        try {
            $item = $this->itemModel->find($itemId);
            $itemIsPublic = false;

            if ($item !== null && $item['status'] === 'published' && ! empty($item['collection_id'])) {
                $collection = $this->collectionModel
                    ->where('id', (int) $item['collection_id'])
                    ->where('visibility', 'public')
                    ->first();
                $itemIsPublic = $collection !== null;
            }

            // Synchronize every S3 thumbnail object, including manual source
            // images that may not be selected as an active responsive variant.
            $allThumbnailFiles = $this->fileModel
                ->where('item_id', $itemId)
                ->where('kind', 'thumbnail')
                ->findAll();

            foreach ($allThumbnailFiles as $thumbnailFile) {
                $thumbnailDiskName = (string) ($thumbnailFile['disk'] ?? $this->storageManager->defaultDiskName());
                if ($thumbnailDiskName !== 's3') {
                    continue;
                }

                $thumbnailPath = (string) ($thumbnailFile['path'] ?? '');
                if ($thumbnailPath === '') {
                    throw new RuntimeException('Thumbnail storage path is empty.');
                }

                $thumbnailDisk = $this->storageManager->disk($thumbnailDiskName);
                if (! $thumbnailDisk->exists($thumbnailPath)) {
                    throw new RuntimeException('Thumbnail source file does not exist.');
                }
                if ($thumbnailDisk->publicUrl($thumbnailPath) === null) {
                    throw new RuntimeException('S3_PUBLIC_URL is required for public S3 thumbnails.');
                }

                $isReferencedByPublicItem = $this->fileModel
                    ->hasPublicThumbnailReference($thumbnailDiskName, $thumbnailPath);
                $thumbnailDisk->setVisibility(
                    $thumbnailPath,
                    $isReferencedByPublicItem ? Visibility::PUBLIC : Visibility::PRIVATE
                );
            }

            $variants = $this->fileModel->findThumbnailVariants($itemId);
            $publishedPaths = [];

            foreach ($variants as $variant => $file) {
                $mimeType = strtolower((string) ($file['mime_type'] ?? ''));
                if (! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
                    continue;
                }

                $diskName = (string) ($file['disk'] ?? $this->storageManager->defaultDiskName());
                $sourcePath = (string) ($file['path'] ?? '');
                if ($sourcePath === '') {
                    throw new RuntimeException('Thumbnail storage path is empty.');
                }

                $disk = $this->storageManager->disk($diskName);
                if (! $disk->exists($sourcePath)) {
                    throw new RuntimeException('Thumbnail source file does not exist.');
                }

                // S3 objects were synchronized above. Never create a local duplicate.
                if ($diskName === 's3') {
                    continue;
                }

                // Other disks exposing a public URL follow the same visibility policy.
                if ($disk->publicUrl($sourcePath) !== null) {
                    $isReferencedByPublicItem = $this->fileModel
                        ->hasPublicThumbnailReference($diskName, $sourcePath);
                    $disk->setVisibility(
                        $sourcePath,
                        $isReferencedByPublicItem ? Visibility::PUBLIC : Visibility::PRIVATE
                    );
                    continue;
                }

                // Local disk: only create a public copy for published/public items.
                if (! $itemIsPublic) {
                    continue;
                }

                $this->ensureSafeDirectory($directory);
                $relativePath = $this->publicPath->relativePath($itemId, $file, (string) $variant);
                $destination = $directory . DIRECTORY_SEPARATOR
                    . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
                $monthDirectory = dirname($destination);
                $this->ensureSafeDirectory(dirname($monthDirectory));
                $this->ensureSafeDirectory($monthDirectory);

                $expectedChecksum = (string) ($file['checksum'] ?? '');
                if (
                    is_file($destination)
                    && $expectedChecksum !== ''
                    && (int) filesize($destination) === (int) ($file['file_size'] ?? -1)
                    && hash_file('sha256', $destination) === $expectedChecksum
                ) {
                    $publishedPaths[] = $relativePath;
                    continue;
                }

                $temporary = $monthDirectory . DIRECTORY_SEPARATOR . '.tmp-' . bin2hex(random_bytes(12));
                $input = $disk->readStream($sourcePath);
                if (! is_resource($input)) {
                    throw new RuntimeException('Unable to read thumbnail source stream.');
                }
                $output = fopen($temporary, 'xb');
                if ($output === false) {
                    fclose($input);
                    throw new RuntimeException('Unable to create temporary public thumbnail.');
                }

                try {
                    $copied = stream_copy_to_stream($input, $output);
                    if ($copied === false || $copied < 1 || ! fflush($output)) {
                        throw new RuntimeException('Unable to copy thumbnail to public directory.');
                    }
                } catch (Throwable $e) {
                    @unlink($temporary);
                    throw $e;
                } finally {
                    if (is_resource($input)) fclose($input);
                    if (is_resource($output)) fclose($output);
                }

                $finfo = new \finfo(FILEINFO_MIME_TYPE);
                $copiedMime = strtolower((string) $finfo->file($temporary));
                if ($copiedMime !== $mimeType) {
                    @unlink($temporary);
                    throw new RuntimeException('Copied thumbnail MIME type does not match its record.');
                }

                @chmod($temporary, 0644);
                if (! rename($temporary, $destination)) {
                    @unlink($temporary);
                    throw new RuntimeException('Unable to publish thumbnail file.');
                }
                $publishedPaths[] = $relativePath;
            }

            // Also removes legacy local copies after switching the default disk to S3.
            $this->removePublicCopies($directory, $itemId, $publishedPaths);
            return true;
        } catch (Throwable $e) {
            log_message('error', 'Thumbnail synchronization failed for item {itemId}: {message}', [
                'itemId' => $itemId,
                'message' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function ensureSafeDirectory(string $directory): void
    {
        if (! is_dir($directory) && ! mkdir($directory, 0755, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create public thumbnail directory.');
        }
        if (is_link($directory)) {
            throw new RuntimeException('Public thumbnail directory must not be a symbolic link.');
        }
    }

    /**
     * Remove all public copies belonging to one item across year/month folders.
     * The scan is constrained to the two-level date layout and one item prefix.
     *
     * @param array<int, string> $exceptPaths Keep these newly synchronized paths.
     */
    private function removePublicCopies(string $directory, int $itemId, array $exceptPaths = []): void
    {
        $pattern = $directory . DIRECTORY_SEPARATOR
            . '[0-9][0-9][0-9][0-9]' . DIRECTORY_SEPARATOR
            . '[0-1][0-9]' . DIRECTORY_SEPARATOR
            . 'item-' . $itemId . '-*';
        $files = glob($pattern);
        if ($files === false) {
            throw new RuntimeException('Unable to scan public thumbnail directories.');
        }

        foreach ($files as $file) {
            $relativePath = str_replace(
                DIRECTORY_SEPARATOR,
                '/',
                substr($file, strlen(rtrim($directory, DIRECTORY_SEPARATOR)) + 1)
            );
            if (in_array($relativePath, $exceptPaths, true)) {
                continue;
            }

            if (is_link($file) || is_file($file)) {
                if (! unlink($file)) {
                    throw new RuntimeException('Unable to remove public thumbnail: ' . basename($file));
                }
                $monthDirectory = dirname($file);
                @rmdir($monthDirectory);
                @rmdir(dirname($monthDirectory));
                continue;
            }

            if (file_exists($file)) {
                throw new RuntimeException('Unexpected entry in public thumbnail directory: ' . basename($file));
            }
        }
    }
}
