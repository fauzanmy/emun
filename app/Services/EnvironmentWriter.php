<?php

namespace App\Services;

use RuntimeException;

class EnvironmentWriter
{
	protected string $envFile;
	protected string $templateFile;

	public function __construct(
		?string $envFile = null,
		?string $templateFile = null
	) {
		$this->envFile = $envFile ?? ROOTPATH . '.env';
		$this->templateFile = $templateFile ?? ROOTPATH . 'env';
	}


	/**
	 * Write application and database configuration to .env.
	 *
	 * @param array{
	 *     hostname: string,
	 *     database: string,
	 *     username: string,
	 *     password: string,
	 *     port: int|string
	 * } $config
	 */
	public function writeDatabaseConfig(
		array $config,
		string $baseURL
	): bool {
		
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

			if (! is_string($config[$key]) && ! is_int($config[$key])) {
				throw new RuntimeException(
					'Invalid database configuration.'
				);
			}
		}

		$port = filter_var(
			$config['port'],
			FILTER_VALIDATE_INT,
			['options' => ['min_range' => 1, 'max_range' => 65535]]
		);

		if ($port === false) {
			throw new RuntimeException('Invalid database port.');
		}

		// Validate application base URL.
		$parsedURL = parse_url($baseURL);

		if (
			$parsedURL === false
			|| ! isset($parsedURL['scheme'], $parsedURL['host'])
			|| ! in_array($parsedURL['scheme'], ['http', 'https'], true)
			|| isset($parsedURL['user'])
			|| isset($parsedURL['pass'])
			|| isset($parsedURL['query'])
			|| isset($parsedURL['fragment'])
		) {
			throw new RuntimeException('Invalid application base URL.');
		}

		$baseURL = rtrim($baseURL, '/') . '/';

		$driver = $config['driver'] ?? null;

		if (
			! is_string($driver)
			|| ! in_array($driver, ['MySQLi', 'Postgre'], true)
		) {
			throw new RuntimeException(
				'Unsupported database driver.'
			);
		}

		$dummyPasswordHash = password_hash(
			bin2hex(random_bytes(32)),
			PASSWORD_BCRYPT,
			['cost' => 12]
		);

		if ($dummyPasswordHash === false) {
			throw new RuntimeException(
				'Unable to generate dummy password hash.'
			);
		}

		$values = [
			'CI_ENVIRONMENT'			=> 'production',
			'app.baseURL'				=> $baseURL,
			'auth.dummyPasswordHash'	=> $dummyPasswordHash,
			'database.default.hostname'	=> (string) $config['hostname'],
			'database.default.database'	=> (string) $config['database'],
			'database.default.username'	=> (string) $config['username'],
			'database.default.password'	=> (string) $config['password'],
			'database.default.DBDriver'	=> $driver,
			'database.default.port'		=> (string) $port,
		];

		if ($driver === 'MySQLi') {
			$values['database.default.charset'] = 'utf8mb4';
		} else {
			$values['database.default.charset'] = 'utf8';
			$values['database.default.schema']  = 'public';
		}

		$content = $this->readEnvironmentFile();

		foreach ($values as $key => $value) {
			$content = $this->setValue($content, $key, $value);
		}

		$this->writeAtomic($content);

		return true;
	}


	/**
	 * Read existing .env or use the project environment template.
	 */
	protected function readEnvironmentFile(): string
	{
		if (is_file($this->envFile)) {
			$content = file_get_contents($this->envFile);

			if ($content === false) {
				throw new RuntimeException(
					'Unable to read environment file.'
				);
			}

			return $content;
		}

		if (is_file($this->templateFile)) {
			$content = file_get_contents($this->templateFile);

			if ($content === false) {
				throw new RuntimeException(
					'Unable to read environment template.'
				);
			}

			return $content;
		}

		return '';
	}

	/**
	 * Update an existing setting or append it if missing.
	 */
	protected function setValue(
		string $content,
		string $key,
		string $value
	): string {
		$line = $key . ' = ' . $this->encodeValue($value);

		$pattern = '/^[ \t]*#?[ \t]*'
			. preg_quote($key, '/')
			. '[ \t]*=.*$/m';

		if (preg_match($pattern, $content)) {
			$replaced = false;

			$content = preg_replace_callback(
				$pattern,
				static function () use ($line, &$replaced) {
					if ($replaced) {
						return '';
					}

					$replaced = true;

					return $line;
				},
				$content
			);

			if ($content === null) {
				throw new RuntimeException(
					'Unable to update environment configuration.'
				);
			}

			return $content;
		}

		return rtrim($content, "\r\n")
			. PHP_EOL
			. $line
			. PHP_EOL;
	}

	/**
	 * Encode a value for CodeIgniter dotenv parsing.
	 */
	protected function encodeValue(string $value): string
	{
		if (preg_match('/[\x00-\x08\x0A-\x1F\x7F]/', $value)) {
			throw new RuntimeException(
				'Invalid environment configuration value.'
			);
		}

		// CI4 resolves ${VARIABLE} expressions when loading .env.
		// Reject them to avoid silently changing the supplied value.
		if (preg_match('/\$\{[a-zA-Z0-9_.]+\}/', $value)) {
			throw new RuntimeException(
				'Environment values cannot contain dotenv interpolation.'
			);
		}

		$value = str_replace(
			['\\', '"'],
			['\\\\', '\\"'],
			$value
		);

		return '"' . $value . '"';
	}

	/**
	 * Write .env atomically.
	 */
	protected function writeAtomic(string $content): void
	{
		$directory = dirname($this->envFile);

		if (! is_dir($directory) || ! is_writable($directory)) {
			throw new RuntimeException(
				'Environment directory is not writable.'
			);
		}

		if (is_file($this->envFile) && ! is_writable($this->envFile)) {
			throw new RuntimeException(
				'Environment file is not writable.'
			);
		}

		$temporaryFile = tempnam($directory, '.emun-env-');

		if ($temporaryFile === false) {
			throw new RuntimeException(
				'Unable to create temporary environment file.'
			);
		}

		try {
			// Ensure the temporary file is in the same directory.
			if (realpath(dirname($temporaryFile)) !== realpath($directory)) {
				throw new RuntimeException(
					'Unable to create temporary environment file.'
				);
			}

			$written = file_put_contents($temporaryFile, $content);

			if ($written !== strlen($content)) {
				throw new RuntimeException(
					'Unable to write environment file.'
				);
			}

			if (is_file($this->envFile)) {
				$permissions = fileperms($this->envFile);

				if ($permissions !== false) {
					chmod($temporaryFile, $permissions & 0777);
				}
			}

			// Set environment file permissions.
			if (! chmod($temporaryFile, 0644)) {
				throw new RuntimeException(
					'Unable to set environment file permissions.'
				);
			}			

			if (! rename($temporaryFile, $this->envFile)) {
				throw new RuntimeException(
					'Unable to finalize environment file.'
				);
			}
		} finally {
			if (is_file($temporaryFile)) {
				@unlink($temporaryFile);
			}
		}
	}
}
