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
	 * Check legacy installation.
	 *
	 * A missing database name means the application has not been
	 * configured yet. A configured but unreachable database must
	 * never be treated as a fresh installation.
	 */
	protected function hasLegacyInstallation(): bool
	{
		$databaseConfig = config('Database')->default;
		$databaseName = $databaseConfig['database'] ?? '';

		// Fresh installation: no database has been configured yet.
		if (! is_string($databaseName) || trim($databaseName) === '') {
			return false;
		}

		try {
			$db = Database::connect();
			$db->initialize();

			foreach ($this->config->requiredTables as $table) {
				if (! $db->tableExists($table)) {
					return false;
				}
			}

			return true;
		} catch (Throwable $e) {
			log_message(
				'error',
				'[Installer] Unable to inspect configured database: {message}',
				['message' => $e->getMessage()]
			);

			throw new RuntimeException(
				'Unable to verify the existing database installation.',
				0,
				$e
			);
		}
	}

	/**
	 * Overall installation status.
	 *
	 * Priority:
	 * 1. Permanent installation marker.
	 * 2. Installation progress marker.
	 * 3. Legacy database detection.
	 */
	public function isInstalled(): bool
	{
		if ($this->hasLockFile()) {
			return true;
		}

		if ($this->isInstallationInProgress()) {
			return false;
		}

		return $this->hasLegacyInstallation();
	}

	/**
	 * Mark installation as started.
	 *
	 * Safe to call multiple times.
	 */
	public function beginInstallation(): bool
	{
		if ($this->hasLockFile()) {
			return false;
		}

		if ($this->isInstallationInProgress()) {
			return true;
		}

		if ($this->hasLegacyInstallation()) {
			return false;
		}

		$handle = @fopen($this->config->progressFile, 'x');

		if ($handle === false) {
			return $this->isInstallationInProgress();
		}

		try {
			$token = bin2hex(random_bytes(32));

			$data = json_encode([
				'status'     => 'in_progress',
				'token'      => $token,
				'started_at' => date(DATE_ATOM),
			], JSON_THROW_ON_ERROR);

			$content = $data . PHP_EOL;

			if (fwrite($handle, $content) !== strlen($content)) {
				throw new RuntimeException(
					'Unable to write installation progress.'
				);
			}

			if (! fflush($handle)) {
				throw new RuntimeException(
					'Unable to flush installation progress.'
				);
			}

			// Bind this installation to the current session so that
			// only the browser that started it can complete it.
			session()->set('emun_install_token', $token);

			return true;
		} catch (Throwable $e) {
			@unlink($this->config->progressFile);

			throw $e;
		} finally {
			fclose($handle);
		}
	}

	/**
	 * Verify that the current session initiated this installation.
	 *
	 * Prevents an attacker who discovers /setup from completing an
	 * installation that was started by another browser session.
	 *
	 * Returns true only when:
	 * - an installation is currently in progress, and
	 * - the token stored in the progress file matches the token
	 *   stored in the current session.
	 */
	public function verifyInstallToken(): bool
	{
		if (! $this->isInstallationInProgress()) {
			return false;
		}

		$content = @file_get_contents($this->config->progressFile);

		if ($content === false) {
			return false;
		}

		$data = json_decode(trim($content), true);

		if (! is_array($data)) {
			return false;
		}

		$storedToken  = $data['token'] ?? '';
		$sessionToken = session('emun_install_token');

		if (! is_string($storedToken) || $storedToken === '') {
			return false;
		}

		if (! is_string($sessionToken) || $sessionToken === '') {
			return false;
		}

		return hash_equals($storedToken, $sessionToken);
	}

	/**
	 * Cancel installation progress.
	 *
	 * Used when initial database configuration cannot be saved.
	 * Must be called while holding the installation process lock.
	 */
	public function cancelInstallation(): bool
	{
		if ($this->hasLockFile()) {
			return false;
		}

		if (! $this->isInstallationInProgress()) {
			return true;
		}

		return @unlink($this->config->progressFile)
			|| ! $this->isInstallationInProgress();
	}

	/**
	 * Mark installation as completed.
	 *
	 * Must only be called after all installation
	 * steps have completed successfully.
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

		$data = json_encode([
			'status'       => 'installed',
			'installed_at' => date(DATE_ATOM),
		], JSON_THROW_ON_ERROR);

		$this->writeAtomicFile(
			$this->config->lockFile,
			$data . PHP_EOL
		);

		// Permanent marker takes priority.
		// Removing progress marker is now safe.
		@unlink($this->config->progressFile);

		return true;
	}

	/**
	 * Write a file atomically.
	 *
	 * Temporary file is created in the same directory
	 * to ensure rename() remains atomic.
	 */
	protected function writeAtomicFile(
		string $target,
		string $content
	): void {
		$directory = dirname($target);

		if (! is_dir($directory) || ! is_writable($directory)) {
			throw new RuntimeException(
				'Installation directory is not writable.'
			);
		}

		$temporaryFile = tempnam($directory, '.emun-install-');

		if ($temporaryFile === false) {
			throw new RuntimeException(
				'Unable to create temporary installation file.'
			);
		}

		try {
			$written = file_put_contents(
				$temporaryFile,
				$content,
				LOCK_EX
			);

			if ($written !== strlen($content)) {
				throw new RuntimeException(
					'Unable to write installation file.'
				);
			}

			if (! @rename($temporaryFile, $target)) {
				throw new RuntimeException(
					'Unable to finalize installation file.'
				);
			}
		} finally {
			if (is_file($temporaryFile)) {
				@unlink($temporaryFile);
			}
		}
	}

	/**
	 * Execute an operation exclusively.
	 *
	 * Wrap the complete installation operation
	 * using this method.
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
			flock($handle, LOCK_UN);
			fclose($handle);
		}
	}
}
