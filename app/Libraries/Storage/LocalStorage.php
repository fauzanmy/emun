<?php

namespace App\Libraries\Storage;

use DateTimeInterface;
use InvalidArgumentException;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;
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

	private ?Filesystem $publicFilesystem = null;
	private ?string $publicRoot = null;

	public function __construct(
		string $root,
		?string $publicRoot = null
	) {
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

		if ($publicRoot !== null && trim($publicRoot) !== '') {
			$publicRoot = rtrim($publicRoot, DIRECTORY_SEPARATOR);

			if (
				! is_dir($publicRoot)
				&& ! mkdir($publicRoot, 0755, true)
				&& ! is_dir($publicRoot)
			) {
				throw new RuntimeException(
					'Unable to create public storage root: ' . $publicRoot
				);
			}

			$realPublicRoot = realpath($publicRoot);

			if (
				$realPublicRoot === false
				|| ! is_dir($realPublicRoot)
			) {
				throw new RuntimeException(
					'Invalid public storage root: ' . $publicRoot
				);
			}

			if (! is_writable($realPublicRoot)) {
				throw new RuntimeException(
					'Public storage root is not writable: ' . $realPublicRoot
				);
			}

			$rootPrefix = rtrim(
				$this->root,
				DIRECTORY_SEPARATOR
			) . DIRECTORY_SEPARATOR;

			$publicRootPrefix = rtrim(
				$realPublicRoot,
				DIRECTORY_SEPARATOR
			) . DIRECTORY_SEPARATOR;

			if (
				$realPublicRoot === $this->root
				|| str_starts_with($publicRootPrefix, $rootPrefix)
				|| str_starts_with($rootPrefix, $publicRootPrefix)
			) {
				throw new InvalidArgumentException(
					'Public storage root and protected storage root must be separate directories.'
				);
			}

			$this->publicRoot = $realPublicRoot;

			$publicAdapter = new LocalFilesystemAdapter(
				$this->publicRoot,
				PortableVisibilityConverter::fromArray([
					'file' => ['public' => 0644, 'private' => 0600],
					'dir'  => ['public' => 0755, 'private' => 0700],
				], Visibility::PUBLIC)
			);

			$this->publicFilesystem = new Filesystem($publicAdapter);
		}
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

		$visibility = $config['visibility'] ?? 'private';

		$isPublicThumbnail = $visibility === 'public'
			&& $this->isThumbnailPath($path);

		if ($isPublicThumbnail && $this->publicFilesystem === null) {
			throw new RuntimeException(
				'Public storage root is not configured.'
			);
		}

		$filesystem = $isPublicThumbnail
			? $this->publicFilesystem
			: $this->filesystem;

		// Original files and non-thumbnail files must never be public.
		$config['visibility'] = $isPublicThumbnail
			? 'public'
			: 'private';

		$filesystem->writeStream($path, $stream, $config);

		$otherFilesystem = $isPublicThumbnail
			? $this->filesystem
			: $this->publicFilesystem;

		if (
			$otherFilesystem !== null
			&& $otherFilesystem->fileExists($path)
		) {
			$otherFilesystem->delete($path);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function readStream(string $path): mixed
	{
		$path = $this->normalizePath($path);

		$filesystem = $this->filesystemForExistingPath($path);

		return $filesystem->readStream($path);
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

		if (
			$this->publicFilesystem !== null
			&& $this->publicFilesystem->fileExists($path)
		) {
			$this->publicFilesystem->delete($path);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function exists(string $path): bool
	{
		$path = $this->normalizePath($path);

		$this->assertNoSymlinkPath($path);

		if ($this->filesystem->fileExists($path)) {
			return true;
		}

		return $this->publicFilesystem !== null
			&& $this->publicFilesystem->fileExists($path);
	}

	/**
	 * {@inheritDoc}
	 */
	public function mimeType(string $path): string
	{
		$path = $this->normalizePath($path);

		return $this->filesystemForExistingPath($path)
			->mimeType($path);
	}

	/**
	 * {@inheritDoc}
	 */
	public function fileSize(string $path): int
	{
		$path = $this->normalizePath($path);

		return $this->filesystemForExistingPath($path)
			->fileSize($path);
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

		if ($this->containsSymlink($path, $this->root)) {
			return null;
		}

		if (
			$this->publicRoot !== null
			&& $this->containsSymlink($path, $this->publicRoot)
		) {
			return null;
		}

		$roots = [$this->root];

		if ($this->publicRoot !== null) {
			$roots[] = $this->publicRoot;
		}

		foreach ($roots as $root) {
			$absolutePath = $root
				. DIRECTORY_SEPARATOR
				. str_replace('/', DIRECTORY_SEPARATOR, $path);

			$realPath = realpath($absolutePath);

			if ($realPath === false || ! is_file($realPath)) {
				continue;
			}

			$rootPrefix = rtrim(
				$root,
				DIRECTORY_SEPARATOR
			) . DIRECTORY_SEPARATOR;

			if (str_starts_with($realPath, $rootPrefix)) {
				return $realPath;
			}
		}

		return null;
	}

	/**
	 * Validate and normalize a storage-relative path.
	 *
	 * Only forward-slash separated relative paths are accepted.
	 */
	public function setVisibility(string $path, string $visibility): void
	{
		$path = $this->normalizePath($path);

		if (! in_array($visibility, ['public', 'authenticated', 'private'], true)) {
			throw new InvalidArgumentException(
				'Invalid storage visibility: ' . $visibility
			);
		}

		$isPublic = $visibility === 'public';

		if ($isPublic && ! $this->isThumbnailPath($path)) {
			throw new InvalidArgumentException(
				'Only thumbnail files can have public visibility.'
			);
		}

		if ($isPublic && $this->publicFilesystem === null) {
			throw new RuntimeException(
				'Public storage root is not configured.'
			);
		}

		$sourceFilesystem = $this->filesystemForExistingPath($path);

		$targetFilesystem = $isPublic
			? $this->publicFilesystem
			: $this->filesystem;

		$targetVisibility = $isPublic ? 'public' : 'private';

		if ($sourceFilesystem === $targetFilesystem) {
			$sourceFilesystem->setVisibility(
				$path,
				$targetVisibility
			);

			$otherFilesystem = $isPublic
				? $this->filesystem
				: $this->publicFilesystem;

			if (
				$otherFilesystem !== null
				&& $otherFilesystem->fileExists($path)
			) {
				$otherFilesystem->delete($path);
			}

			return;
		}

		$stream = $sourceFilesystem->readStream($path);

		try {
			$targetFilesystem->writeStream(
				$path,
				$stream,
				['visibility' => $targetVisibility]
			);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}

		$sourceFilesystem->delete($path);
	}

	public function publicUrl(string $path): ?string
	{
		$path = $this->normalizePath($path);

		if (
			$this->publicRoot === null
			|| ! $this->isThumbnailPath($path)
		) {
			return null;
		}

		helper('url');

		$encodedPath = implode(
			'/',
			array_map('rawurlencode', explode('/', $path))
		);

		return base_url('uploads/' . $encodedPath);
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

	private function isThumbnailPath(string $path): bool
	{
		return str_starts_with($path, 'thumbnails/');
	}

	/**
	 * Resolve the filesystem containing an existing file.
	 *
	 * Protected storage is checked first.
	 */
	private function filesystemForExistingPath(
		string $path,
		bool $required = true
	): ?Filesystem {
		$this->assertNoSymlinkPath($path);

		if ($this->filesystem->fileExists($path)) {
			return $this->filesystem;
		}

		if (
			$this->publicFilesystem !== null
			&& $this->publicFilesystem->fileExists($path)
		) {
			return $this->publicFilesystem;
		}

		if ($required) {
			throw new RuntimeException(
				'Storage file does not exist: ' . $path
			);
		}

		return null;
	}

	/**
	 * Check whether any path segment is a symbolic link.
	 */
	private function containsSymlink(
		string $path,
		string $root
	): bool {
		$current = $root;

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
		if ($this->containsSymlink($path, $this->root)) {
			throw new RuntimeException(
				'Storage path must not contain symbolic links.'
			);
		}

		if (
			$this->publicRoot !== null
			&& $this->containsSymlink($path, $this->publicRoot)
		) {
			throw new RuntimeException(
				'Storage path must not contain symbolic links.'
			);
		}
	}

}
