<?php

namespace App\Services;

use Config\Database;
use RuntimeException;
use Throwable;

class DatabaseConnectionTester
{
	/**
	 * Test a database connection without changing .env.
	 *
	 * Supports MySQLi and PostgreSQL drivers.
	 *
	 * @param array{
	 *     hostname: string,
	 *     database: string,
	 *     username: string,
	 *     password: string,
	 *     port: int|string
	 * } $config
	 */
	public function test(array $config): array
	{
		try {
			$connectionConfig = $this->buildConnectionConfig($config);
		} catch (RuntimeException $e) {
			return [
				'passed'  => false,
				'message' => $e->getMessage(),
			];
		}

		$db = null;

		try {
			$db = Database::connect($connectionConfig, false);

			$db->initialize();

			// Verify that the selected database can execute a query.
			if ($db->query('SELECT 1') === false) {
				throw new RuntimeException('Database query failed.');
			}

			return [
				'passed'  => true,
				'message' => 'Database connection successful.',
			];
		} catch (Throwable $e) {
			// Do not expose database errors or credentials to the user.
			return [
				'passed'  => false,
				'message' => 'Unable to connect to the database. Please check your database configuration.',
			];
		} finally {
			if ($db !== null) {
				try {
					$db->close();
				} catch (Throwable $e) {
					// Ignore connection cleanup errors.
				}
			}
		}
	}

	/**
	 * Validate and prepare a temporary database configuration.
	 */
	protected function buildConnectionConfig(array $config): array
	{
		$required = [
			'driver',
			'hostname',
			'database',
			'username',
			'password',
			'port',
		];

		foreach ($required as $key) {
			if (! array_key_exists($key, $config)) {
				throw new RuntimeException(
					'Incomplete database configuration.'
				);
			}
		}

		$driver = $config['driver'];

		if (
			! is_string($driver)
			|| ! in_array($driver, ['MySQLi', 'Postgre'], true)
		) {
			throw new RuntimeException(
				'Unsupported database driver.'
			);
		}

		$extension = $driver === 'Postgre' ? 'pgsql' : 'mysqli';

		if (! extension_loaded($extension)) {
			throw new RuntimeException(
				'The PHP extension ' . $extension . ' is required for this database driver.'
			);
		}

		foreach (['hostname', 'database', 'username', 'password'] as $key) {
			if (! is_string($config[$key])) {
				throw new RuntimeException(
					'Invalid database configuration.'
				);
			}

			$value = $config[$key];

			if (preg_match('/[\x00-\x1F\x7F]/', $value)) {
				throw new RuntimeException(
					'Database configuration contains invalid characters.'
				);
			}

			if (preg_match('/\$\{[a-zA-Z0-9_.]+\}/', $value)) {
				throw new RuntimeException(
					'Database configuration contains an invalid dotenv expression.'
				);
			}
		}

		foreach (['hostname', 'database', 'username'] as $key) {
			if (trim($config[$key]) === '') {
				throw new RuntimeException(
					'Hostname, database and username are required.'
				);
			}
		}

		if (! is_int($config['port']) && ! is_string($config['port'])) {
			throw new RuntimeException('Invalid database port.');
		}

		$port = filter_var(
			$config['port'],
			FILTER_VALIDATE_INT,
			['options' => ['min_range' => 1, 'max_range' => 65535]]
		);

		if ($port === false) {
			throw new RuntimeException('Invalid database port.');
		}

		$connectionConfig = [
			'DSN'        => '',
			'hostname'   => $config['hostname'],
			'username'   => $config['username'],
			'password'   => $config['password'],
			'database'   => $config['database'],
			'DBDriver'   => $driver,
			'DBPrefix'   => '',
			'pConnect'   => false,
			'DBDebug'    => false,
			'port'       => $port,
			'failover'   => [],
			'dateFormat' => [
				'date'     => 'Y-m-d',
				'datetime' => 'Y-m-d H:i:s',
				'time'     => 'H:i:s',
			],
		];

		if ($driver === 'MySQLi') {
			$connectionConfig = array_merge(
				$connectionConfig,
				[
					'charset'  => 'utf8mb4',
					'DBCollat' => 'utf8mb4_general_ci',
					'encrypt'  => false,
					'compress' => false,
					'strictOn' => false,
				]
			);
		} else {
			$connectionConfig = array_merge(
				$connectionConfig,
				[
					'schema'  => 'public',
					'charset' => 'utf8',
				]
			);
		}

		return $connectionConfig;
	}
}
