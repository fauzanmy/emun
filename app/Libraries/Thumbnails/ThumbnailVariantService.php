<?php

declare(strict_types=1);

namespace App\Libraries\Thumbnails;

use App\Libraries\Images\ImageEngineManager;
use App\Libraries\Images\ImageProcessingSettings;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use RuntimeException;
use Throwable;

/**
 * Creates the set of image variants of one thumbnail asset.
 *
 * Reads a source image (never modifies it), renders the enabled variants
 * with ImageEngineManager and writes them to thumbnails/Y/m/ on the default
 * disk. One call produces one set; nothing is written to the database, so a
 * failure leaves neither files nor records behind and never touches the
 * source. The small variant is always created.
 *
 * The result is shaped for ThumbnailService:
 *
 *   variants        name => {path, width, height, size}   (metadata.variants)
 *   representative  {name, path, mime_type, extension, file_size, checksum}
 *                   the largest variant; its path is the asset path
 */
class ThumbnailVariantService
{
	/** Largest first: the representative variant of an asset. */
	private const RENDER_ORDER = ['large', 'medium', 'small'];

	private StorageManager $storage;
	private ImageEngineManager $engine;
	private ImageProcessingSettings $settings;

	public function __construct(
		?StorageManager $storage = null,
		?ImageEngineManager $engine = null,
		?ImageProcessingSettings $settings = null
	) {
		$this->storage  = $storage ?? service('storage');
		$this->engine   = $engine ?? new ImageEngineManager();
		$this->settings = $settings ?? new ImageProcessingSettings();
	}

	/**
	 * Generate variants from a file on the local filesystem.
	 *
	 * @param string $access public | authenticated | private; decides the
	 *                       storage area the variants are written to
	 * @return array{
	 *     variants: array<string, array{path:string, width:int, height:int, size:int}>,
	 *     representative: array{name:string, path:string, mime_type:string, extension:string, file_size:int, checksum:string}
	 * }
	 */
	public function generateFromFile(string $localPath, string $access = ThumbnailService::ACCESS_PRIVATE): array
	{
		$temporaryDirectory = $this->createTemporaryDirectory();
		$written            = [];

		try {
			$rendered = $this->engine->generate(
				$localPath,
				$temporaryDirectory,
				$this->renderSettings()
			);

			if ($rendered === []) {
				throw new RuntimeException('No thumbnail variant was generated.');
			}

			$disk      = $this->storage->disk();
			$directory = 'thumbnails/' . date('Y/m');
			$variants  = [];
			$checksums = [];

			foreach (self::RENDER_ORDER as $name) {
				if (! isset($rendered[$name])) {
					continue;
				}

				$file = $rendered[$name];
				$path = $directory . '/' . $file['stored_name'];

				$checksum = hash_file('sha256', (string) $file['full_path']);
				$size     = filesize((string) $file['full_path']);

				if ($checksum === false || $size === false || $size < 1) {
					throw new RuntimeException('Unable to read the generated ' . $name . ' variant.');
				}

				$this->write($disk, (string) $file['full_path'], $path, $access);
				$written[] = $path;

				$variants[$name] = [
					'path'   => $path,
					'width'  => (int) $file['width'],
					'height' => (int) $file['height'],
					'size'   => $size,
				];
				$checksums[$name] = [
					'checksum'  => $checksum,
					'mime_type' => (string) $file['mime_type'],
					'extension' => (string) $file['extension'],
				];
			}

			$name = array_key_first($variants);

			return [
				'variants'       => $variants,
				'representative' => [
					'name'      => $name,
					'path'      => $variants[$name]['path'],
					'mime_type' => $checksums[$name]['mime_type'],
					'extension' => $checksums[$name]['extension'],
					'file_size' => $variants[$name]['size'],
					'checksum'  => $checksums[$name]['checksum'],
				],
			];
		} catch (Throwable $e) {
			$this->delete($written);

			throw $e instanceof RuntimeException
				? $e
				: new RuntimeException('Unable to generate thumbnail variants: ' . $e->getMessage(), 0, $e);
		} finally {
			$this->removeDirectory($temporaryDirectory);
		}
	}

	/**
	 * Generate variants from an object in storage (local or remote).
	 *
	 * @param string|null $diskName Disk of the source; the default disk when null
	 * @return array<string, mixed> See generateFromFile()
	 */
	public function generateFromStorage(
		string $sourcePath,
		?string $diskName = null,
		string $access = ThumbnailService::ACCESS_PRIVATE
	): array {
		$disk      = $this->storage->disk($diskName);
		$localPath = $disk->localPath($sourcePath);

		if ($localPath !== null) {
			return $this->generateFromFile($localPath, $access);
		}

		$temporary = tempnam(sys_get_temp_dir(), 'emun-source-');
		if ($temporary === false) {
			throw new RuntimeException('Unable to create a temporary source file.');
		}

		$input  = null;
		$output = null;

		try {
			$input  = $disk->readStream($sourcePath);
			$output = fopen($temporary, 'wb');

			if (! is_resource($input) || $output === false || stream_copy_to_stream($input, $output) === false) {
				throw new RuntimeException('Unable to copy the source image.');
			}

			fclose($output);
			$output = null;

			return $this->generateFromFile($temporary, $access);
		} finally {
			if (is_resource($input)) {
				fclose($input);
			}
			if (is_resource($output)) {
				fclose($output);
			}
			if (is_file($temporary)) {
				@unlink($temporary);
			}
		}
	}

	/**
	 * Delete generated objects. Failures are logged, never raised.
	 *
	 * @param list<string> $paths
	 */
	public function delete(array $paths): void
	{
		if ($paths === []) {
			return;
		}

		$disk = $this->storage->disk();

		foreach ($paths as $path) {
			try {
				$disk->delete($path);
			} catch (Throwable $e) {
				log_message('warning', 'Unable to remove thumbnail object {path}: {message}', [
					'path'    => $path,
					'message' => $e->getMessage(),
				]);
			}
		}
	}

	// ------------------------------------------------------------------
	// Internals
	// ------------------------------------------------------------------

	/**
	 * Image settings with the small variant forced on and disabled
	 * variants removed.
	 *
	 * @return array<string, mixed>
	 */
	private function renderSettings(): array
	{
		$settings = $this->settings->all();

		$settings['variants']['small']['enabled'] = true;
		$settings['variants'] = array_filter(
			$settings['variants'],
			static fn (array $variant): bool => ! empty($variant['enabled'])
		);

		return $settings;
	}

	private function write(StorageInterface $disk, string $localFile, string $path, string $access): void
	{
		$stream = fopen($localFile, 'rb');

		if ($stream === false) {
			throw new RuntimeException('Unable to open the generated image.');
		}

		try {
			$disk->writeStream($path, $stream, ['visibility' => $access]);
		} finally {
			fclose($stream);
		}
	}

	private function createTemporaryDirectory(): string
	{
		$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'emun-variants-' . bin2hex(random_bytes(8));

		if (! mkdir($directory, 0700) && ! is_dir($directory)) {
			throw new RuntimeException('Unable to create a temporary image directory.');
		}

		return $directory;
	}

	private function removeDirectory(string $directory): void
	{
		foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
			if (is_file($file)) {
				@unlink($file);
			}
		}

		@rmdir($directory);
	}
}
