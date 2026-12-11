<?php

declare(strict_types=1);

namespace App\Libraries;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use League\Flysystem\Visibility;
use RuntimeException;
use Throwable;

/**
 * Creates one private, cached preview for a dashboard image request.
 * Preview objects are stored on the same disk as their source file.
 */
class ItemImagePreviewService
{
    private const ALLOWED_MIME_TYPES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    private StorageManager $storageManager;
    private ImageEngineManager $engineManager;
    private ImageProcessingSettings $settings;

    public function __construct(
        ?StorageManager $storageManager = null,
        ?ImageEngineManager $engineManager = null,
        ?ImageProcessingSettings $settings = null
    ) {
        $this->storageManager = $storageManager ?? service('storage');
        $this->engineManager = $engineManager ?? new ImageEngineManager();
        $this->settings = $settings ?? new ImageProcessingSettings();
    }

    /**
     * @param array<string, mixed> $source item_files record
     * @return array{path:string, mime_type:string}
     */
    public function getPreview(array $source): array
    {
        $fileId = (int) ($source['id'] ?? 0);
        $mimeType = strtolower((string) ($source['mime_type'] ?? ''));
        $diskName = trim((string) ($source['disk'] ?? ''));
        if ($diskName === '') {
            $diskName = $this->storageManager->defaultDiskName();
        }
        $sourcePath = (string) ($source['path'] ?? '');

        if ($fileId < 1 || $sourcePath === '' || ! in_array($mimeType, self::ALLOWED_MIME_TYPES, true)) {
            throw new RuntimeException('Invalid image preview source.');
        }

        $disk = $this->storageManager->disk($diskName);
        if (! $disk->exists($sourcePath)) {
            throw new RuntimeException('Image preview source does not exist.');
        }

        $basePath = 'images/previews/' . $fileId;
        foreach ([
            'webp' => 'image/webp',
            'jpg'  => 'image/jpeg',
        ] as $extension => $previewMime) {
            $cachedPath = $basePath . '.' . $extension;
            if ($disk->exists($cachedPath)) {
                // Fail closed if an older preview was accidentally made public.
                $disk->setVisibility($cachedPath, Visibility::PRIVATE);
                return ['path' => $cachedPath, 'mime_type' => $previewMime];
            }
        }

        return $this->generate($disk, $sourcePath, $basePath);
    }

    public function deleteForSource(int $fileId, string $diskName): void
    {
        if ($fileId < 1) {
            return;
        }

        $disk = $this->storageManager->disk($diskName);
        foreach (['webp', 'jpg'] as $extension) {
            $path = 'images/previews/' . $fileId . '.' . $extension;
            if ($disk->exists($path)) {
                $disk->delete($path);
            }
        }
    }

    /**
     * @return array{path:string, mime_type:string}
     */
    private function generate(StorageInterface $disk, string $sourcePath, string $basePath): array
    {
        $sourceTemporaryPath = null;
        $outputDirectory = null;

        try {
            $source = $this->createLocalSource($disk, $sourcePath);
            $localSourcePath = $source['path'];
            $sourceTemporaryPath = $source['temporary'] ? $localSourcePath : null;

            $outputDirectory = sys_get_temp_dir()
                . DIRECTORY_SEPARATOR . 'emun-preview-'
                . bin2hex(random_bytes(8));

            if (! mkdir($outputDirectory, 0700) && ! is_dir($outputDirectory)) {
                throw new RuntimeException('Unable to create preview working directory.');
            }

            $settings = $this->settings->all();
            $settings['variants'] = [
                'large' => [
                    'enabled' => true,
                    'width'   => 1200,
                    'height'  => 1200,
                    'crop'    => false,
                ],
            ];

            $generatedVariants = $this->engineManager->generate(
                $localSourcePath,
                $outputDirectory,
                $settings
            );
            $generated = $generatedVariants['large'] ?? null;

            if (! is_array($generated) || ! is_file((string) ($generated['full_path'] ?? ''))) {
                throw new RuntimeException('Image engine did not produce a preview.');
            }

            $extension = strtolower((string) ($generated['extension'] ?? ''));
            $mimeType = strtolower((string) ($generated['mime_type'] ?? ''));
            if (! in_array($extension, ['webp', 'jpg'], true)
                || ! in_array($mimeType, ['image/webp', 'image/jpeg'], true)) {
                throw new RuntimeException('Unsupported preview image format.');
            }

            $previewPath = $basePath . '.' . $extension;
            if (! $disk->exists($previewPath)) {
                $stream = fopen((string) $generated['full_path'], 'rb');
                if ($stream === false) {
                    throw new RuntimeException('Unable to open generated preview.');
                }

                try {
                    $disk->writeStream($previewPath, $stream, [
                        'visibility' => Visibility::PRIVATE,
                        'mimetype'   => $mimeType,
                    ]);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            } else {
                $disk->setVisibility($previewPath, Visibility::PRIVATE);
            }

            return ['path' => $previewPath, 'mime_type' => $mimeType];
        } finally {
            if ($sourceTemporaryPath !== null && is_file($sourceTemporaryPath)) {
                @unlink($sourceTemporaryPath);
            }

            if ($outputDirectory !== null && is_dir($outputDirectory)) {
                foreach (glob($outputDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
                    if (is_file($file) || is_link($file)) {
                        @unlink($file);
                    }
                }
                @rmdir($outputDirectory);
            }
        }
    }

    /**
     * @return array{path:string, temporary:bool}
     */
    private function createLocalSource(StorageInterface $disk, string $path): array
    {
        $localPath = $disk->localPath($path);
        if ($localPath !== null) {
            return ['path' => $localPath, 'temporary' => false];
        }

        $temporaryPath = tempnam(sys_get_temp_dir(), 'emun-preview-source-');
        if ($temporaryPath === false) {
            throw new RuntimeException('Unable to create temporary preview source.');
        }

        $input = null;
        $output = null;
        try {
            $input = $disk->readStream($path);
            if (! is_resource($input)) {
                throw new RuntimeException('Unable to read preview source stream.');
            }

            $output = fopen($temporaryPath, 'wb');
            if ($output === false) {
                throw new RuntimeException('Unable to open temporary preview source.');
            }

            $copied = stream_copy_to_stream($input, $output);
            if ($copied === false || $copied < 1 || ! fflush($output)) {
                throw new RuntimeException('Unable to stage preview source.');
            }

            return ['path' => $temporaryPath, 'temporary' => true];
        } catch (Throwable $e) {
            @unlink($temporaryPath);
            throw $e;
        } finally {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                fclose($output);
            }
        }
    }
}
