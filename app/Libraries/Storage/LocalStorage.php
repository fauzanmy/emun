<?php

namespace App\Libraries\Storage;

use DateTimeInterface;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use RuntimeException;

/**
 * Local filesystem storage driver.
 *
 * Uses Flysystem as the underlying filesystem abstraction.
 */
class LocalStorage implements StorageInterface
{
	private Filesystem $filesystem;

	private string $root;

	public function __construct(string $root)
	{
		$root = rtrim($root, DIRECTORY_SEPARATOR);

		if ($root === '') {
			throw new InvalidArgumentException(
				'Local storage root cannot be empty.'
			);
		}

		if (
			! is_dir($root)
			&& ! mkdir($root, 0750, true)
			&& ! is_dir($root)
		) {
			throw new RuntimeException(
				'Unable to create local storage root: ' . $root
			);
		}

		$realRoot = realpath($root);

		if ($realRoot === false || ! is_dir($realRoot)) {
			throw new RuntimeException(
				'Invalid local storage root: ' . $root
			);
		}

		if (! is_writable($realRoot)) {
			throw new RuntimeException(
				'Local storage root is not writable: ' . $realRoot
			);
		}

		$this->root = $realRoot;

		$adapter = new LocalFilesystemAdapter($this->root);

		$this->filesystem = new Filesystem($adapter);
	}

	public function writeStream(
		string $path,
		mixed $stream,
		array $config = []
	): void {
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		if (! is_resource($stream)) {
			throw new InvalidArgumentException(
				'A valid stream resource is required.'
			);
		}

		$metadata = stream_get_meta_data($stream);
		$mode     = $metadata['mode'] ?? '';

		if (! is_string($mode) || ! strpbrk($mode, 'r+')) {
			throw new InvalidArgumentException(
				'The supplied stream must be readable.'
			);
		}

		$this->filesystem->writeStream(
			$path,
			$stream,
			$config
		);
	}

	/**
	 * {@inheritDoc}
	 */
	public function readStream(string $path): mixed
	{
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		return $this->filesystem->readStream($path);
	}

	/**
	 * {@inheritDoc}
	 */
	public function delete(string $path): void
	{
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		if ($this->filesystem->fileExists($path)) {
			$this->filesystem->delete($path);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function exists(string $path): bool
	{
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		return $this->filesystem->fileExists($path);
	}

	/**
	 * {@inheritDoc}
	 */
	public function mimeType(string $path): string
	{
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		return $this->filesystem->mimeType($path);
	}

	/**
	 * {@inheritDoc}
	 */
	public function fileSize(string $path): int
	{
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		return $this->filesystem->fileSize($path);
	}

	/**
	 * Local storage does not require temporary URLs.
	 *
	 * {@inheritDoc}
	 */
	public function temporaryUrl(
		string $path,
		DateTimeInterface $expiresAt,
		array $options = []
	): ?string {
		return null;
	}

	/**
	 * Return the absolute local path of an existing file.
	 *
	 * Returns null if the file does not exist or resolves outside
	 * the configured storage root.
	 *
	 * {@inheritDoc}
	 */
	public function localPath(string $path): ?string
	{
		$path = $this->normalizePath($path);

		$absolutePath = $this->root
			. DIRECTORY_SEPARATOR
			. str_replace('/', DIRECTORY_SEPARATOR, $path);

		$realPath = realpath($absolutePath);

		if ($realPath === false || ! is_file($realPath)) {
			return null;
		}

		$rootPrefix = rtrim(
			$this->root,
			DIRECTORY_SEPARATOR
		) . DIRECTORY_SEPARATOR;

		if (! str_starts_with($realPath, $rootPrefix)) {
			return null;
		}

		return $realPath;
	}

	/**
	 * Validate and normalize a storage-relative path.
	 *
	 * Only forward-slash separated relative paths are accepted.
	 */
	public function setVisibility(string $path, string $visibility): void
	{
		$path = $this->normalizePath($path);
		$this->assertNoSymlinkPath($path);
		$this->filesystem->setVisibility($path, $visibility);
	}

	public function publicUrl(string $path): ?string
	{
		$this->normalizePath($path);
		return null;
	}

	private function normalizePath(string $path): string
	{
		if (
			$path === ''
			|| str_contains($path, "\0")
			|| str_contains($path, '\\')
			|| str_starts_with($path, '/')
			|| preg_match('/^[A-Za-z]:/', $path) === 1
		) {
			throw new InvalidArgumentException(
				'Invalid storage path.'
			);
		}

		$segments = explode('/', $path);

		foreach ($segments as $segment) {
			if (
				$segment === ''
				|| $segment === '.'
				|| $segment === '..'
			) {
				throw new InvalidArgumentException(
					'Invalid storage path segment.'
				);
			}
		}

		return implode('/', $segments);
	}

	/**
	 * Check whether any path segment is a symbolic link.
	 */
	private function containsSymlink(string $path): bool
	{
		$current = $this->root;

		foreach (explode('/', $path) as $segment) {
			$current .= DIRECTORY_SEPARATOR . $segment;

			if (is_link($current)) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Reject storage paths containing symbolic links.
	 */
	private function assertNoSymlinkPath(string $path): void
	{
		if ($this->containsSymlink($path)) {
			throw new RuntimeException(
				'Storage path must not contain symbolic links.'
			);
		}
	}

}
