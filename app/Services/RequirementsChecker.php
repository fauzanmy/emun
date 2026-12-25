<?php

namespace App\Services;

class RequirementsChecker
{
	/**
	 * Run all installation requirement checks.
	 */
	public function check(): array
	{
		$required = [
			$this->checkPhpVersion(),
			$this->checkExtension('intl', 'PHP Intl'),
			$this->checkExtension('mbstring', 'PHP Mbstring'),
			$this->checkDatabaseDriver(),
			$this->checkExtension('fileinfo', 'PHP Fileinfo'),
			$this->checkExtension('json', 'PHP JSON'),
			$this->checkWritableDirectory(),
			$this->checkEnvironmentFile(),
		];

		$recommended = [
			$this->checkExtension('gd', 'PHP GD'),
			$this->checkExtension('zip', 'PHP Zip'),
		];

		return [
			'required'     => $required,
			'recommended'  => $recommended,
			'canContinue'  => ! in_array(false, array_column($required, 'passed'), true),
		];
	}

	/**
	 * Check minimum PHP version.
	 */
	protected function checkPhpVersion(): array
	{
		$passed = version_compare(PHP_VERSION, '8.2.0', '>=');

		return [
			'name'    => 'PHP 8.2 or higher',
			'passed'  => $passed,
			'message' => $passed
				? 'PHP ' . PHP_VERSION
				: 'PHP 8.2 or higher is required. Current version: ' . PHP_VERSION,
		];
	}

	/**
	 * Check whether a PHP extension is loaded.
	 */
	protected function checkExtension(string $extension, string $name): array
	{
		$passed = extension_loaded($extension);

		return [
			'name'    => $name,
			'passed'  => $passed,
			'message' => $passed
				? 'Extension is available.'
				: 'Extension ' . $extension . ' is not loaded.',
		];
	}

	/**
	 * Check whether at least one supported database driver is available.
	 */
	protected function checkDatabaseDriver(): array
	{
		$hasMysqli = extension_loaded('mysqli');
		// CodeIgniter's Postgre driver uses the pgsql extension, not PDO.
		$hasPgsql  = extension_loaded('pgsql');

		$passed = $hasMysqli || $hasPgsql;

		return [
			'name'    => 'Database Driver',
			'passed'  => $passed,
			'message' => $passed
				? 'At least one supported database driver is available.'
				: 'At least one database driver (mysqli or pgsql extension) must be installed.',
		];
	}

	/**
	 * Check whether the writable directory is available.
	 */
	protected function checkWritableDirectory(): array
	{
		$passed = is_dir(WRITEPATH) && is_writable(WRITEPATH);

		return [
			'name'    => 'Writable directory',
			'passed'  => $passed,
			'message' => $passed
				? 'Writable directory is accessible.'
				: 'The writable directory must exist and be writable.',
		];
	}

	/**
	 * Check whether the .env file can be updated.
	 */
	protected function checkEnvironmentFile(): array
	{
		$envFile = ROOTPATH . '.env';

		$passed = is_file($envFile)
			? is_writable($envFile)
			: is_writable(ROOTPATH);

		return [
			'name'    => '.env file',
			'passed'  => $passed,
			'message' => $passed
				? 'Environment file can be updated.'
				: 'The .env file or application root directory must be writable.',
		];
	}
}