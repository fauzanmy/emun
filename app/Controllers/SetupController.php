<?php

namespace App\Controllers;

use App\Database\Seeds\SystemSeeder;
use App\Services\AdministratorCreator;
use App\Services\DatabaseConnectionTester;
use App\Services\EnvironmentWriter;
use App\Services\InstallationMigrationRunner;
use App\Services\InstallationService;
use App\Services\RequirementsChecker;
use CodeIgniter\Database\Exceptions\DatabaseException;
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
			return redirect()->to(site_url('setup/migration'));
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
		$config = [
			'hostname' => $this->request->getPost('hostname'),
			'database' => $this->request->getPost('database'),
			'username' => $this->request->getPost('username'),
			'password' => $this->request->getPost('password') ?? '',
			'port'     => $this->request->getPost('port'),
		];

		// Keep non-sensitive values for the form.
		$old = [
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

					// Test the submitted database configuration.
					$test = (new DatabaseConnectionTester())->test($config);

					if (! $test['passed']) {
						return $test;
					}

					// Create installation progress marker.
					if (! $installation->beginInstallation()) {
						return [
							'passed'  => false,
							'message' => 'An existing installation was detected. Setup cannot continue.',
						];
					}

					// Save database configuration to .env.
					if (! (new EnvironmentWriter())->writeDatabaseConfig($config)) {
						return [
							'passed'  => false,
							'message' => 'Unable to write database configuration.',
						];
					}

					return [
						'passed'  => true,
						'message' => 'Database configuration saved.',
					];
				}
			);

			if (! $result['passed']) {
				return redirect()
					->to(site_url('setup/database'))
					->with('setup_error', $result['message'])
					->with('setup_old', $old);
			}

			// A new request is required to load the updated .env.
			return redirect()->to(site_url('setup/migration'));

		} catch (Throwable $e) {
			log_message('error', '[Installer] Database setup failed: {message}', [
				'message' => $e->getMessage(),
			]);

			return redirect()
				->to(site_url('setup/database'))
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
			return redirect()->to(site_url('setup/database'));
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

			return redirect()->to(site_url('setup/administrator'));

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
			return redirect()->to(site_url('setup/database'));
		}

		if (! $installation->tablesInstalled()) {
			return redirect()->to(site_url('setup/migration'));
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
					->to(site_url('setup/administrator'))
					->with('setup_error', $result['message'])
					->with('setup_old', $old);
			}

			return redirect()->to(site_url('setup/complete'));

		} catch (Throwable $e) {
			log_message('error', '[Installer] Administrator creation failed: {message}', [
				'message' => $e->getMessage(),
			]);

			return redirect()
				->to(site_url('setup/administrator'))
				->with('setup_error', $e->getMessage())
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
				return redirect()->to(site_url('setup/administrator'));
			}

			return redirect()->to(site_url('setup'));
		}

		return view('setup/complete');
	}
}