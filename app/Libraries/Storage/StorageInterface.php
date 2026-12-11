<?php

namespace App\Libraries\Storage;

use DateTimeInterface;

/**
 * Contract for all storage drivers.
 *
 * Storage drivers must support stream-based file operations.
 */
interface StorageInterface
{
	/**
	 * Write a stream to the given storage path.
	 *
	 * @param resource $stream Readable stream resource.
	 * @param array<string, mixed> $config Flysystem write configuration.
	 */
	public function writeStream(
		string $path,
		mixed $stream,
		array $config = []
	): void;

	/**
	 * Read a file as a stream.
	 *
	 * The caller is responsible for closing the returned stream.
	 *
	 * @return resource
	 */
	public function readStream(string $path): mixed;

	/**
	 * Delete a file from storage.
	 */
	public function delete(string $path): void;

	/**
	 * Check whether a file exists.
	 */
	public function exists(string $path): bool;

	/**
	 * Get the MIME type of a stored file.
	 */
	public function mimeType(string $path): string;

	/**
	 * Get the size of a stored file in bytes.
	 */
	public function fileSize(string $path): int;

	/**
	 * Generate a temporary URL for a stored file.
	 *
	 * Returns null when the storage driver does not support temporary URLs.
	 *
	 * @param array<string, mixed> $options
	 */
	public function temporaryUrl(
		string $path,
		DateTimeInterface $expiresAt,
		array $options = []
	): ?string;

	/**
	 * Get the absolute local filesystem path.
	 *
	 * Returns null when the storage driver does not expose a local path.
	 */
	public function localPath(string $path): ?string;

	/**
	 * Set the visibility of a stored object.
	 *
	 * @param string $visibility Flysystem visibility: public or private.
	 */
	public function setVisibility(string $path, string $visibility): void;

	/**
	 * Return a stable public URL when this disk exposes one.
	 * Returns null for disks served through an application endpoint.
	 */
	public function publicUrl(string $path): ?string;
}