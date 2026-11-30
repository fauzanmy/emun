<?php

namespace App\Controllers;

use App\Services\AdministratorCreator;
use App\Services\DatabaseConnectionTester;
use App\Services\EnvironmentWriter;
use App\Services\InstallationMigrationRunner;
use App\Services\InstallationService;
use App\Services\RequirementsChecker;
use Config\Database;
use Throwable;

class SetupController extends BaseController
{
	/**
	 * Display installation welcome page.
	 */
	public function welcome()
	{
		return view('setup/welcome');
	}

	/**
	 * Check server requirements.
	 */
	public function requirements()
	{
		$requirements = (new RequirementsChecker())->check();

		return view('setup/requirements', [
			'requirements' => $requirements,
		]);
	}

	/**
	 * Display database configuration form.
	 */
	public function database()
	{
		$installation = new InstallationService();

		if ($installation->isInstallationInProgress()) {
			return redirect()->to($this->appPath('setup/migration'));
		}

		return view('setup/database', [
			'error' => session()->getFlashdata('setup_error'),
			'old'   => session()->getFlashdata('setup_old') ?? [],
		]);
	}


	/**
	 * Test database connection and save configuration.
	 */
	public function saveDatabase()
	{
		$driver = $this->request->getPost('driver');

		if (! is_string($driver)) {
			$driver = '';
		}

		$defaultPort = $driver === 'Postgre'
			? '5432'
			: '3306';

		$port = $this->request->getPost('port');

		if (
			(! is_string($port) && ! is_int($port))
			|| (string) $port === ''
		) {
			$port = $defaultPort;
		}

		$config = [
			'driver'   => $driver,
			'hostname' => $this->request->getPost('hostname'),
			'database' => $this->request->getPost('database'),
			'username' => $this->request->getPost('username'),
			'password' => $this->request->getPost('password') ?? '',
			'port'     => $port,
		];

		// Keep non-sensitive values for the form.
		$old = [
			'driver'   => $config['driver'],
			'hostname' => $config['hostname'],
			'database' => $config['database'],
			'username' => $config['username'],
			'port'     => $config['port'],
		];

		try {
			$result = (new InstallationService())->withInstallationLock(
				function () use ($config): array {
					$installation = new InstallationService();

					if ($installation->isInstalled()) {
						return [
							'passed'  => false,
							'message' => 'Emun is already installed.',
						];
					}

					// Do not reuse an existing installation progress marker.
					if ($installation->isInstallationInProgress()) {
						return [
							'passed'  => false,
							'message' => 'An installation is already in progress.',
						];
					}

					// Test the submitted database configuration.
					$test = (new DatabaseConnectionTester())->test($config);

					if (! $test['passed']) {
						return $test;
					}

					// Resolve base URL before creating the progress marker.
					$baseURL = $this->getApplicationBaseURL();

					// Create installation progress marker.
					if (! $installation->beginInstallation()) {
						return [
							'passed'  => false,
							'message' => 'An existing installation was detected. Setup cannot continue.',
						];
					}

					try {
						// Save database configuration to .env.
						$written = (new EnvironmentWriter())->writeDatabaseConfig(
							$config,
							$baseURL
						);

						if (! $written) {
							$installation->cancelInstallation();

							return [
								'passed'  => false,
								'message' => 'Unable to write database configuration.',
							];
						}
					} catch (Throwable $e) {
						// Remove the marker created by this request.
						if (! $installation->cancelInstallation()) {
							log_message(
								'error',
								'[Installer] Unable to remove installation progress marker.'
							);
						}

						throw $e;
					}

					return [
						'passed'  => true,
						'message' => 'Database configuration saved.',
					];
				}
			);

			if (! $result['passed']) {
				return redirect()
					->to($this->appPath('setup/database'))
					->with('setup_error', $result['message'])
					->with('setup_old', $old);
			}

			// A new request is required to load the updated .env.
			return redirect()->to($this->appPath('setup/migration'));

		} catch (Throwable $e) {
			log_message('error', '[Installer] Database setup failed: {message}', [
				'message' => $e->getMessage(),
			]);

			return redirect()
				->to($this->appPath('setup/database'))
				->with('setup_error', 'Unable to save database configuration. Please try again.')
				->with('setup_old', $old);
		}
	}


	/**
	 * Run database migrations and system seeder.
	 */
	public function migration()
	{
		$installation = new InstallationService();

		if (! $installation->isInstallationInProgress()) {
			return redirect()->to($this->appPath('setup/database'));
		}

		if (! $installation->verifyInstallToken()) {
			return $this->response
				->setStatusCode(403)
				->setBody(
					'Installation session is invalid or has expired. '
					. 'Only the browser that started this installation can continue.'
				);
		}

		try {
			$result = $installation->withInstallationLock(
				function (): array {
					// Run migrations first.
					$migration = (new InstallationMigrationRunner())->run();

					if (! $migration['passed']) {
						return $migration;
					}

					// Initialize required system settings.
					Database::seeder()->call('SystemSeeder');

					return [
						'passed'  => true,
						'message' => 'Database migration completed successfully.',
					];
				}
			);

			if (! $result['passed']) {
				return view('setup/migration', [
					'error' => $result['message'],
				]);
			}

			return redirect()->to($this->appPath('setup/administrator'));

		} catch (Throwable $e) {
			log_message('error', '[Installer] Migration failed: {message}', [
				'message' => $e->getMessage(),
			]);

			return view('setup/migration', [
				'error' => 'Database initialization failed. Please check the server logs and try again.',
			]);
		}
	}

	/**
	 * Display first administrator form.
	 */
	public function administrator()
	{
		$installation = new InstallationService();

		if (! $installation->isInstallationInProgress()) {
			return redirect()->to($this->appPath('setup/database'));
		}

		if (! $installation->verifyInstallToken()) {
			return $this->response
				->setStatusCode(403)
				->setBody(
					'Installation session is invalid or has expired. '
					. 'Only the browser that started this installation can continue.'
				);
		}

		if (! $installation->tablesInstalled()) {
			return redirect()->to($this->appPath('setup/migration'));
		}

		return view('setup/administrator', [
			'error' => session()->getFlashdata('setup_error'),
			'old'   => session()->getFlashdata('setup_old') ?? [],
		]);
	}

	/**
	 * Create the first super administrator.
	 */
	public function createAdministrator()
	{
		$installation = new InstallationService();

		if (
			! $installation->isInstallationInProgress()
			|| ! $installation->verifyInstallToken()
		) {
			return $this->response
				->setStatusCode(403)
				->setBody(
					'Installation session is invalid or has expired. '
					. 'Only the browser that started this installation can complete it.'
				);
		}

		$data = [
			'email'            => $this->request->getPost('email'),
			'username'         => $this->request->getPost('username'),
			'password'         => $this->request->getPost('password'),
			'password_confirm' => $this->request->getPost('password_confirm'),
		];

		// Never preserve passwords in flash data.
		$old = [
			'email'    => $data['email'],
			'username' => $data['username'],
		];

		try {
			$result = (new InstallationService())->withInstallationLock(
				function () use ($data): array {
					$installation = new InstallationService();

					if (! $installation->isInstallationInProgress()) {
						return [
							'passed'  => false,
							'message' => 'Installation has not been started.',
						];
					}

					if (! $installation->tablesInstalled()) {
						return [
							'passed'  => false,
							'message' => 'Database migrations have not been completed.',
						];
					}

					$db = Database::connect();

					// Normal installation: create the first administrator.
					$userCount = $db->table('users')->countAllResults();

					if ($userCount === 0) {
						(new AdministratorCreator())->create($data);
					} else {
						/*
						 * Recovery:
						 * If the administrator was already created but
						 * installed.lock could not be written, allow the
						 * installation to finish only when exactly one
						 * user exists and that user belongs to superadmin.
						 */
						if (! $this->hasSingleSuperAdministrator($db)) {
							return [
								'passed'  => false,
								'message' => 'An existing user was detected. Administrator creation is not allowed.',
							];
						}
					}

					// Permanent marker is created only after verification.
					if (! $installation->markInstalled()) {
						return [
							'passed'  => false,
							'message' => 'Unable to finalize the installation.',
						];
					}

					return [
						'passed'  => true,
						'message' => 'Installation completed.',
					];
				}
			);

			if (! $result['passed']) {
				return redirect()
					->to($this->appPath('setup/administrator'))
					->with('setup_error', $result['message'])
					->with('setup_old', $old);
			}

			return redirect()->to($this->appPath('setup/complete'));

		} catch (Throwable $e) {
			log_message('error', '[Installer] Administrator creation failed: {message}', [
				'message' => $e->getMessage(),
			]);

			return redirect()
				->to($this->appPath('setup/administrator'))
				->with(
					'setup_error',
					'Unable to create administrator. Please check the server logs and try again.'
				)
				->with('setup_old', $old);
		}
	}

	/**
	 * Verify that exactly one user exists and belongs to superadmin.
	 *
	 * Used only to recover from a failure after administrator creation
	 * but before the permanent installation marker was written.
	 */
	private function hasSingleSuperAdministrator($db): bool
	{
		if ($db->table('users')->countAllResults() !== 1) {
			return false;
		}

		return $db->table('auth_groups_users')
			->where('group', 'superadmin')
			->countAllResults() === 1;
	}

	/**
	 * Display installation completion page.
	 */
	public function complete()
	{
		$installation = new InstallationService();

		if (! $installation->isInstalled()) {
			if ($installation->isInstallationInProgress()) {
				return redirect()->to($this->appPath('setup/administrator'));
			}

			return redirect()->to($this->appPath('setup'));
		}

		return view('setup/complete');
	}

	/**
	 * Detect application base URL from the current installation request.
	 */
	private function getApplicationBaseURL(): string
	{
		$host = $this->getRequestHost();

		$https = $this->request->getServer('HTTPS');

		$scheme = (
			is_string($https)
			&& $https !== ''
			&& strtolower($https) !== 'off'
		) ? 'https' : 'http';

		$scriptName = $this->request->getServer('SCRIPT_NAME');
		$directory = is_string($scriptName)
			? dirname($scriptName)
			: '';

		$basePath = (
			$directory === '.'
			|| $directory === DIRECTORY_SEPARATOR
		)
			? ''
			: '/' . trim(str_replace('\\', '/', $directory), '/');

		return $scheme . '://' . $host . $basePath . '/';
	}

	/**
	 * Build an application URL.
	 */
	private function appPath(string $path = ''): string
	{
		return $this->getApplicationBaseURL()
			. ltrim($path, '/');
	}

	/**
	 * Validate request hostname.
	 */
	private function getRequestHost(): string
	{
		$hostHeader = $this->request->getServer('HTTP_HOST');

		if (! is_string($hostHeader) || $hostHeader === '') {
			throw new \RuntimeException(
				'Unable to determine application hostname.'
			);
		}

		$hostParts = parse_url('http://' . $hostHeader);

		if (
			$hostParts === false
			|| empty($hostParts['host'])
			|| isset($hostParts['user'])
			|| isset($hostParts['pass'])
			|| isset($hostParts['path'])
			|| isset($hostParts['query'])
			|| isset($hostParts['fragment'])
		) {
			throw new \RuntimeException(
				'Invalid application hostname.'
			);
		}

		$host = trim($hostParts['host'], '[]');

		$isValidHost = filter_var($host, FILTER_VALIDATE_IP)
			|| filter_var(
				$host,
				FILTER_VALIDATE_DOMAIN,
				FILTER_FLAG_HOSTNAME
			)
			|| strtolower($host) === 'localhost';

		if (! $isValidHost) {
			throw new \RuntimeException(
				'Invalid application hostname.'
			);
		}

		$authority = str_contains($host, ':')
			? '[' . $host . ']'
			: $host;

		if (isset($hostParts['port'])) {
			$authority .= ':' . $hostParts['port'];
		}

		return $authority;
	}

}