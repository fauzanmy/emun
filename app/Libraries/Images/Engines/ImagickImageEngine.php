<?php

declare(strict_types=1);

namespace App\Libraries\Images\Engines;

use Imagick;
use ImagickException;
use RuntimeException;
use Throwable;

class ImagickImageEngine implements ImageEngineInterface
{
	private const MAX_IMAGE_DIMENSION = 10000;
	private const MAX_IMAGE_PIXELS = 24_000_000;
	private const MAX_RESOURCE_MEMORY = 128 * 1024 * 1024;
	private const MAX_RESOURCE_DISK = 256 * 1024 * 1024;

	public function name(): string
	{
		return 'imagick';
	}

	public function isAvailable(): bool
	{
		return extension_loaded('imagick') && class_exists(Imagick::class);
	}

	public function generateVariants(string $sourcePath, string $destinationDirectory, array $settings): array
	{
		if (! $this->isAvailable() || ! is_file($sourcePath) || ! is_readable($sourcePath)) {
			throw new RuntimeException('Imagick engine or readable image source is unavailable.');
		}

		$results = [];
		$source  = null;

		try {
			$this->applyResourceLimits();

			// Probe the first frame before loading the image.
			$probe = new Imagick();

			try {
				$probe->pingImage($sourcePath . '[0]');

				$this->assertSafeDimensions(
					$probe->getImageWidth(),
					$probe->getImageHeight()
				);
			} finally {
				$probe->clear();
			}

			// Read only the first frame to avoid loading an entire animation.
			$source = new Imagick();
			$source->readImage($sourcePath . '[0]');
			$source->autoOrient();
			$source->setImagePage(0, 0, 0, 0);

			$this->assertSafeDimensions(
				$source->getImageWidth(),
				$source->getImageHeight()
			);

			if (
				! is_dir($destinationDirectory)
				&& ! @mkdir($destinationDirectory, 0700, true)
				&& ! is_dir($destinationDirectory)
			) {
				throw new RuntimeException('Unable to create image output directory.');
			}

			$baseName = bin2hex(random_bytes(16));

			foreach (($settings['variants'] ?? []) as $variant => $options) {
				if (! is_array($options)) {
					throw new RuntimeException('Invalid image variant settings.');
				}

				if (empty($options['enabled'])) {
					continue;
				}

				$image = clone $source;

				try {
					$downscaled = $this->resize($image, $options);

					// Sharpen only what was downscaled (see GdImageEngine).
					if (
						! empty($settings['sharpen'])
						&& $downscaled
						&& $image->getImageWidth() >= 3
						&& $image->getImageHeight() >= 3
					) {
						$image->sharpenImage(0, 0.35);
					}

					$file = $this->encode(
						$image,
						$destinationDirectory,
						$settings,
						$baseName,
						(string) $variant
					);

					if ($file === null) {
						throw new RuntimeException(
							'Imagick failed to encode the ' . $variant . ' variant.'
						);
					}

					$results[$variant] = $file;
				} finally {
					$image->clear();
				}
			}

			return $results;
		} catch (ImagickException $e) {
			$this->cleanupGeneratedFiles($results);

			throw new RuntimeException(
				'Imagick failed to process the source image.',
				0,
				$e
			);
		} catch (Throwable $e) {
			$this->cleanupGeneratedFiles($results);

			throw $e;
		} finally {
			if ($source instanceof Imagick) {
				$source->clear();
			}
		}
	}

	private function applyResourceLimits(): void
	{
		$raw = trim((string) ini_get('memory_limit'));

		if ($raw === '' || $raw === '-1') {
			$limit = self::MAX_RESOURCE_MEMORY;
		} else {
			$unit  = strtolower(substr($raw, -1));
			$value = (float) $raw;

			$bytes = (int) ($value * match ($unit) {
				'g'     => 1024 ** 3,
				'm'     => 1024 ** 2,
				'k'     => 1024,
				default => 1,
			});

			$limit = max(
				16 * 1024 * 1024,
				min(
					self::MAX_RESOURCE_MEMORY,
					(int) floor($bytes * 0.60)
				)
			);
		}

		$limits = [
			Imagick::RESOURCETYPE_MEMORY => $limit,
			Imagick::RESOURCETYPE_MAP    => $limit,
			Imagick::RESOURCETYPE_DISK   => self::MAX_RESOURCE_DISK,
		];

		foreach ($limits as $type => $value) {
			if (! Imagick::setResourceLimit($type, $value)) {
				throw new RuntimeException('Unable to apply Imagick resource limits.');
			}
		}
	}

	private function assertSafeDimensions(int $width, int $height): void
	{
		if (
			$width < 1
			|| $height < 1
			|| $width > self::MAX_IMAGE_DIMENSION
			|| $height > self::MAX_IMAGE_DIMENSION
			|| ($width * $height) > self::MAX_IMAGE_PIXELS
		) {
			throw new RuntimeException('Source image exceeds safe processing limits.');
		}
	}

	/**
	 * @return bool Whether the image was downscaled (never upscaled).
	 */
	private function resize(Imagick $image, array $options): bool
	{
		$sourceWidth  = $image->getImageWidth();
		$sourceHeight = $image->getImageHeight();

		$targetWidth  = (int) ($options['width'] ?? 0);
		$targetHeight = (int) ($options['height'] ?? 0);

		if (
			$targetWidth < 1
			|| $targetHeight < 1
			|| $targetWidth > self::MAX_IMAGE_DIMENSION
			|| $targetHeight > self::MAX_IMAGE_DIMENSION
		) {
			throw new RuntimeException('Invalid image variant dimensions.');
		}

		if (! empty($options['crop'])) {
			$ratio = max(
				$targetWidth / $sourceWidth,
				$targetHeight / $sourceHeight
			);

			$cropWidth = max(
				1,
				min($sourceWidth, (int) floor($targetWidth / $ratio))
			);

			$cropHeight = max(
				1,
				min($sourceHeight, (int) floor($targetHeight / $ratio))
			);

			$x = (int) floor(($sourceWidth - $cropWidth) / 2);
			$y = (int) floor(($sourceHeight - $cropHeight) / 2);

			$image->cropImage($cropWidth, $cropHeight, $x, $y);

			$scale = min(
				1,
				$targetWidth / $cropWidth,
				$targetHeight / $cropHeight
			);
		} else {
			$scale = min(
				1,
				$targetWidth / $sourceWidth,
				$targetHeight / $sourceHeight
			);
		}

		$width = max(
			1,
			(int) round($image->getImageWidth() * $scale)
		);

		$height = max(
			1,
			(int) round($image->getImageHeight() * $scale)
		);

		$downscaled = $width !== $image->getImageWidth()
			|| $height !== $image->getImageHeight();

		if ($downscaled) {
			$image->resizeImage(
				$width,
				$height,
				Imagick::FILTER_LANCZOS,
				1,
				true
			);
		}

		$image->setImagePage(0, 0, 0, 0);

		return $downscaled;
	}

	/** @return array<string, mixed>|null */
	private function encode(
		Imagick $image,
		string $directory,
		array $settings,
		string $baseName,
		string $variant
	): ?array {
		$suffix = match ($variant) {
			'small'  => 's',
			'medium' => 'm',
			'large'  => 'l',
			default  => throw new RuntimeException('Unknown image variant.'),
		};

		$base      = $baseName . '-' . $suffix;
		$webpPath  = $directory . DIRECTORY_SEPARATOR . $base . '.webp';
		$jpegPath  = $directory . DIRECTORY_SEPARATOR . $base . '.jpg';

		$webpQuality = max(
			1,
			min(100, (int) ($settings['quality']['webp'] ?? 85))
		);

		$jpegQuality = max(
			1,
			min(100, (int) ($settings['quality']['jpeg'] ?? 85))
		);

		// Try WebP first.
		if (in_array('WEBP', array_map('strtoupper', Imagick::queryFormats('WEBP')), true)) {
			$webp = clone $image;

			try {
				$webp->setImageFormat('webp');
				$webp->setImageCompressionQuality($webpQuality);
				$webp->stripImage();

				if (
					$webp->writeImage($webpPath)
					&& is_file($webpPath)
					&& ($fileSize = @filesize($webpPath)) !== false
					&& $fileSize > 0
				) {
					return [
						'stored_name' => basename($webpPath),
						'extension'   => 'webp',
						'mime_type'   => 'image/webp',
						'width'       => $webp->getImageWidth(),
						'height'      => $webp->getImageHeight(),
						'full_path'   => $webpPath,
						'engine'      => 'imagick',
					];
				}
			} catch (ImagickException) {
				// Continue with JPEG when WebP encoding fails.
			} finally {
				$webp->clear();
			}
		}

		// Remove any incomplete WebP output.
		@unlink($webpPath);

		// Fall back to JPEG.
		$jpeg = clone $image;

		try {
			$jpeg->setImageBackgroundColor('white');

			if ($jpeg->getImageAlphaChannel()) {
				$jpeg->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
			}

			$jpeg->setImageFormat('jpeg');
			$jpeg->setImageCompression(Imagick::COMPRESSION_JPEG);
			$jpeg->setImageCompressionQuality($jpegQuality);
			$jpeg->stripImage();

			if (
				! $jpeg->writeImage($jpegPath)
				|| ! is_file($jpegPath)
				|| ($fileSize = @filesize($jpegPath)) === false
				|| $fileSize < 1
			) {
				@unlink($jpegPath);

				return null;
			}

			return [
				'stored_name' => basename($jpegPath),
				'extension'   => 'jpg',
				'mime_type'   => 'image/jpeg',
				'width'       => $jpeg->getImageWidth(),
				'height'      => $jpeg->getImageHeight(),
				'full_path'   => $jpegPath,
				'engine'      => 'imagick',
			];
		} catch (ImagickException $e) {
			@unlink($jpegPath);

			throw $e;
		} finally {
			$jpeg->clear();
		}
	}

	/**
	 * @param array<string|int, array<string, mixed>> $results
	 */
	private function cleanupGeneratedFiles(array $results): void
	{
		foreach ($results as $result) {
			$path = $result['full_path'] ?? null;

			if (is_string($path) && is_file($path)) {
				@unlink($path);
			}
		}
	}
}
