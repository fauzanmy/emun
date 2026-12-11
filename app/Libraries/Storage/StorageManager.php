<?php

namespace App\Libraries\Storage;

use Config\Storage;
use InvalidArgumentException;
use RuntimeException;

/**
 * Resolves and manages configured storage disks.
 *
 * Storage instances are cached for the lifetime of this manager instance.
 */
class StorageManager
{
	/**
	 * Resolved storage instances.
	 *
	 * @var array<string, StorageInterface>
	 */
	private array $instances = [];

	private Storage $config;

	public function __construct(?Storage $config = null)
	{
		$this->config = $config ?? new Storage();

		$this->validateDefaultDisk();
	}

	/**
	 * Resolve a storage disk.
	 *
	 * When no disk name is provided, the configured default disk is used.
	 */
	public function disk(?string $name = null): StorageInterface
	{
		$name = $name ?? $this->defaultDiskName();

		if (isset($this->instances[$name])) {
			return $this->instances[$name];
		}

		$diskConfig = $this->getDiskConfig($name);

		$driver = $diskConfig['driver'] ?? null;

		if (! is_string($driver) || $driver === '') {
			throw new RuntimeException(
				'Storage driver is not configured for disk: ' . $name
			);
		}

		$storage = match ($driver) {
			'local' => $this->createLocalDisk($name, $diskConfig),
			's3'    => $this->createS3Disk($name, $diskConfig),

			default => throw new RuntimeException(
				'Unsupported storage driver: ' . $driver
			),
		};

		$this->instances[$name] = $storage;

		return $storage;
	}

	/**
	 * Get the configured default disk name.
	 */
	public function defaultDiskName(): string
	{
		if ($this->config->default === 's3' && ! $this->isS3Configured()) {
			return 'local';
		}

		return $this->config->default;
	}

	/**
	 * A bucket and region are required to consider S3 configured.
	 * Credentials may be supplied by the AWS SDK provider chain.
	 */
	private function isS3Configured(): bool
	{
		$disk = $this->config->disks['s3'] ?? null;

		return is_array($disk)
			&& ($disk['driver'] ?? null) === 's3'
			&& is_string($disk['bucket'] ?? null)
			&& trim($disk['bucket']) !== ''
			&& is_string($disk['region'] ?? null)
			&& trim($disk['region']) !== '';
	}

	/**
	 * Retrieve and validate a disk configuration.
	 *
	 * @return array<string, mixed>
	 */
	private function getDiskConfig(string $name): array
	{
		if ($name === '' || ! array_key_exists($name, $this->config->disks)) {
			throw new InvalidArgumentException(
				'Storage disk is not configured: ' . $name
			);
		}

		$diskConfig = $this->config->disks[$name];

		if (! is_array($diskConfig)) {
			throw new RuntimeException(
				'Invalid storage configuration for disk: ' . $name
			);
		}

		return $diskConfig;
	}

	/**
	 * Create a local storage driver.
	 *
	 * @param array<string, mixed> $diskConfig
	 */
	private function createLocalDisk(
		string $name,
		array $diskConfig
	): StorageInterface {
		$root = $diskConfig['root'] ?? null;

		if (! is_string($root) || trim($root) === '') {
			throw new RuntimeException(
				'Local storage root is not configured for disk: ' . $name
			);
		}

		return new LocalStorage($root);
	}

	/**
	 * Create an S3-compatible storage driver.
	 *
	 * @param array<string, mixed> $diskConfig
	 */
	private function createS3Disk(
		string $name,
		array $diskConfig
	): StorageInterface {
		try {
			return new S3Storage($diskConfig);
		} catch (\Throwable $e) {
			throw new RuntimeException(
				'Unable to initialize S3 storage disk: ' . $name,
				0,
				$e
			);
		}
	}

	/**
	 * Validate that the configured default disk exists.
	 */
	private function validateDefaultDisk(): void
	{
		if (
			! is_string($this->config->default)
			|| trim($this->config->default) === ''
		) {
			throw new RuntimeException(
				'Default storage disk is not configured.'
			);
		}

		$this->getDiskConfig($this->defaultDiskName());
	}
}