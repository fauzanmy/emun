<?php

namespace App\Services;

use Config\Database;
use Config\Installer;
use RuntimeException;
use Throwable;

class InstallationService
{
	protected Installer $config;

	public function __construct()
	{
		$this->config = config('Installer');
	}

	/**
	 * Check database connection.
	 */
	public function databaseConnected(): bool
	{
		try {
			$db = Database::connect();
			$db->initialize();

			return true;
		} catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * Check all required tables exist.
	 */
	public function tablesInstalled(): bool
	{
		try {
			$db = Database::connect();

			foreach ($this->config->requiredTables as $table) {
				if (! $db->tableExists($table)) {
					return false;
				}
			}

			return true;
		} catch (Throwable $e) {
			return false;
		}
	}

	/**
	 * Check permanent installation marker.
	 */
	public function hasLockFile(): bool
	{
		return is_file($this->config->lockFile);
	}

	/**
	 * Check installation progress marker.
	 */
	public function isInstallationInProgress(): bool
	{
		return is_file($this->config->progressFile);
	}

	/**
	 * Overall installation status.
	 *
	 * The database check is retained for backward
	 * compatibility with existing Emun installations.
	 */
	public function isInstalled(): bool
	{
		if ($this->hasLockFile()) {
			return true;
		}

		if ($this->isInstallationInProgress()) {
			return false;
		}

		return $this->databaseConnected()
			&& $this->tablesInstalled();
	}

	/**
	 * Mark installation as started.
	 */
	public function beginInstallation(): bool
	{
		if ($this->isInstalled()) {
			return false;
		}

		if ($this->isInstallationInProgress()) {
			return true;
		}

		$handle = @fopen($this->config->progressFile, 'x');

		if ($handle === false) {
			return $this->isInstallationInProgress();
		}

		try {
			$data = json_encode([
				'status'     => 'in_progress',
				'started_at' => date(DATE_ATOM),
			], JSON_THROW_ON_ERROR);

			if (fwrite($handle, $data . PHP_EOL) === false) {
				throw new RuntimeException(
					'Unable to write installation progress.'
				);
			}

			fflush($handle);

			return true;
		} catch (Throwable $e) {
			@unlink($this->config->progressFile);

			throw $e;
		} finally {
			fclose($handle);
		}
	}

	/**
	 * Mark installation as completed.
	 *
	 * This must only be called after all installation
	 * steps, including Super Administrator creation,
	 * have completed successfully.
	 */
	public function markInstalled(): bool
	{
		if ($this->hasLockFile()) {
			return true;
		}

		if (! $this->isInstallationInProgress()) {
			throw new RuntimeException(
				'Installation has not been started.'
			);
		}

		$handle = @fopen($this->config->lockFile, 'x');

		if ($handle === false) {
			return $this->hasLockFile();
		}

		try {
			$data = json_encode([
				'status'       => 'installed',
				'installed_at' => date(DATE_ATOM),
			], JSON_THROW_ON_ERROR);

			if (fwrite($handle, $data . PHP_EOL) === false) {
				throw new RuntimeException(
					'Unable to write installation lock.'
				);
			}

			fflush($handle);
		} catch (Throwable $e) {
			@unlink($this->config->lockFile);

			throw $e;
		} finally {
			fclose($handle);
		}

		// Permanent lock takes priority.
		// Removing progress marker is now safe.
		@unlink($this->config->progressFile);

		return true;
	}

	/**
	 * Execute an operation exclusively.
	 *
	 * Prevents concurrent installation operations.
	 */
	public function withInstallationLock(callable $callback): mixed
	{
		$handle = @fopen($this->config->processLockFile, 'c');

		if ($handle === false) {
			throw new RuntimeException(
				'Unable to access installation process lock.'
			);
		}

		try {
			if (! flock($handle, LOCK_EX | LOCK_NB)) {
				throw new RuntimeException(
					'Another installation process is running.'
				);
			}

			return $callback();
		} finally {
			if (is_resource($handle)) {
				flock($handle, LOCK_UN);
				fclose($handle);
			}
		}
	}
}