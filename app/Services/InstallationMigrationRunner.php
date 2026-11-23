<?php

namespace App\Services;

use Config\Database;
use Config\Services;
use Throwable;

class InstallationMigrationRunner
{
	/**
	 * Run all pending application and package migrations.
	 */
	public function run(): array
	{
		try {
			// Use the database configuration loaded by the current request.
			// The installer must redirect to a new request after writing .env.
			$db = Database::connect();

			$db->initialize();

			if (! in_array($db->DBDriver, ['MySQLi', 'Postgre'], true)) {
				return [
					'passed'  => false,
					'message' => 'Unsupported database driver: ' . $db->DBDriver,
				];
			}

			if ($db->query('SELECT 1') === false) {
				throw new \RuntimeException('Database connection test failed.');
			}

			// Create a fresh migration runner using the configured connection.
			$migrations = Services::migrations(null, $db, false);

			// Include migrations from all registered namespaces.
			// This is required for Shield and other installed packages.
			$migrations->setNamespace(null);

			if (! $migrations->latest()) {
				return [
					'passed'  => false,
					'message' => 'Database migrations could not be completed.',
				];
			}

			return [
				'passed'  => true,
				'message' => 'Database migrations completed successfully.',
			];
		} catch (Throwable $e) {
			log_message(
				'error',
				'Installation migration failed: ' . $e->getMessage()
			);

			return [
				'passed'  => false,
				'message' => 'Database migrations failed. Please check the database and migration configuration.',
			];
		}
	}
}
