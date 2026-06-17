<?php

namespace App\Database\Seeds;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use Faker\Factory;

/**
 * UserSeeder
 *
 * Seeds user accounts for CI4 Shield with the following distribution:
 * - 1 superadmin (fixed account)
 * - 2 admin      (fixed accounts)
 * - 3 editor     (fixed accounts)
 * - 24 author    (random username & email via Faker)
 * - 100 user     (random username & email via Faker)
 *
 * Run: php spark db:seed UserSeeder
 */
class UserSeeder extends Seeder
{
	/**
	 * Account Count Configuration
	 */
	private const COUNT = [
		'superadmin' => 1,
		'admin'      => 2,
		'editor'     => 3,
		'author'     => 24,
		'user'       => 100,
	];

	/**
	 * Default password shared across all seeded accounts.
	 */
	private const DEFAULT_PASSWORD = 'Password@123';

	/**
	 * Main Entry Point
	 */
	public function run(): void
	{
		$faker = Factory::create();
		$now   = date('Y-m-d H:i:s');

		$allAccounts = array_merge(
			$this->namedAccounts(),
			$this->randomAccounts($faker, 'author', self::COUNT['author']),
			$this->randomAccounts($faker, 'user', self::COUNT['user'])
		);

		// Use database transactions to ensure data consistency in case of runtime errors
		$this->db->transStart();

		$userIdMap = $this->insertUsers($allAccounts, $now);
		$this->insertIdentities($allAccounts, $userIdMap, $now);
		$this->insertGroups($allAccounts, $userIdMap, $now);

		$this->db->transComplete();

		$this->printSummary($allAccounts);
	}

	/**
	 * Fixed Accounts (Named Accounts)
	 *
	 * Returns accounts with predetermined usernames and emails.
	 * Can be safely modified without affecting the generator logic.
	 */
	private function namedAccounts(): array
	{
		return [
			// Superadmin
			[
				'username' => 'superadmin',
				'email' => 'superadmin@example.com',
				'group' => 'superadmin'
			],

			// Admin
			[
				'username' => 'admin',
				'email' => 'admin@example.com',
				'group' => 'admin'
			],
			[
				'username' => 'ademin',
				'email' => 'ademin@example.com',
				'group' => 'admin'
			],

			// Editor
			[
				'username' => 'editor',
				'email' => 'editor@example.com',
				'group' => 'editor'
			],
			[
				'username' => 'reviewer',
				'email' => 'reviewer@example.com',
				'group' => 'editor'
			],
			[
				'username' => 'librarian',
				'email' => 'librarian@example.com',
				'group' => 'editor'
			],
		];
	}

	/**
	 * Random Account Generator
	 *
	 * Generates random accounts using Faker. Faker::unique() ensures
	 * there are no duplicate usernames or emails within a single seeder session.
	 */
	private function randomAccounts(\Faker\Generator $faker, string $group, int $count): array
	{
		$accounts = [];

		for ($i = 0; $i < $count; $i++) {
			$accounts[] = [
				'username' => $faker->unique()->userName(),
				'email'    => $faker->unique()->safeEmail(),
				'group'    => $group,
			];
		}

		return $accounts;
	}

	/**
	 * Database Insertions
	 *
	 * Performs batch insertion into the `users` table, then returns a mapping
	 * array of username => id to be used during related tables insertion.
	 *
	 * @return array<string, int> ['username' => user_id, ...]
	 */
	private function insertUsers(array $accounts, string $now): array
	{
		// Prepare batch data: only targeting columns in the `users` table
		$rows = array_map(fn(array $acc): array => [
			'username'       => $acc['username'],
			'status'         => null,
			'status_message' => null,
			'active'         => 1,
			'last_active'    => $now,
			'created_at'     => $now,
			'updated_at'     => $now,
		], $accounts);

		$this->db->table('users')->insertBatch($rows);

		// Fetch newly inserted IDs for mapping; uses whereIn to execute in a single query
		$usernames = array_column($accounts, 'username');
		$inserted  = $this->db->table('users')
			->select('id, username')
			->whereIn('username', $usernames)
			->get()
			->getResultArray();

		// Return username => id map for efficient O(1) lookups in subsequent loops
		return array_column($inserted, 'id', 'username');
	}

	/**
	 * Batch inserts data into the `auth_identities` table.
	 * Shield stores emails as `secret` and hashed passwords as `secret2`.
	 */
	private function insertIdentities(array $accounts, array $userIdMap, string $now): void
	{
		$hashedPassword = password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT);

		$rows = [];
		foreach ($accounts as $acc) {
			$userId = $userIdMap[$acc['username']] ?? null;
			if ($userId === null) {
				continue; // Skip if user_id is not found (should not happen structurally)
			}

			$rows[] = [
				'user_id'      => $userId,
				'type'         => 'email_password', // Default Shield login type
				'name'         => 'default',
				'secret'       => $acc['email'],    // Email acts as the login identifier
				'secret2'      => $hashedPassword,  // Hashed password
				'expires'      => null,
				'extra'        => null,
				'force_reset'  => 0,
				'last_used_at' => null,
				'created_at'   => $now,
				'updated_at'   => $now,
			];
		}

		$this->db->table('auth_identities')->insertBatch($rows);
	}

	/**
	 * Batch inserts data into the `auth_groups_users` table.
	 *
	 * @return void
	 */
	private function insertGroups(array $accounts, array $userIdMap, string $now): void
	{
		$rows = [];
		foreach ($accounts as $acc) {
			$userId = $userIdMap[$acc['username']] ?? null;
			if ($userId === null) {
				continue;
			}

			$rows[] = [
				'user_id'    => $userId,
				'group'      => $acc['group'],
				'created_at' => $now,
			];
		}

		$this->db->table('auth_groups_users')->insertBatch($rows);
	}

	/**
	 * CLI Output Summary
	 *
	 * @return void
	 */
	private function printSummary(array $accounts): void
	{
		// Calculate group distributions from actual data
		$distribution = array_count_values(array_column($accounts, 'group'));

		CLI::newLine();
		CLI::write('✓ UserSeeder completed successfully!', 'green');
		CLI::write(str_repeat('─', 35));

		foreach (self::COUNT as $group => $expected) {
			$actual = $distribution[$group] ?? 0;
			CLI::write(sprintf('  %-12s : %d accounts', $group, $actual));
		}

		CLI::write(str_repeat('─', 35));
		CLI::write(sprintf('  Total Accounts : %d', count($accounts)));
		CLI::write(sprintf('  Password       : %s', self::DEFAULT_PASSWORD), 'yellow');
		CLI::newLine();
	}
}