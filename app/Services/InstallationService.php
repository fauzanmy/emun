<?php

namespace App\Services;

use Config\Database;
use Config\Installer;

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
		} catch (\Throwable $e) {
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
		} catch (\Throwable $e) {
			return false;
		}
	}

	/**
	 * Overall installation status.
	 */
	public function isInstalled(): bool
	{
		return $this->databaseConnected()
			&& $this->tablesInstalled();
	}

	/**
	 * Future installer lock support.
	 */
	public function hasLockFile(): bool
	{
		return is_file($this->config->lockFile);
	}
}
