<?php

namespace App\Database\Seeds\Core;

use CodeIgniter\CLI\CLI;
use CodeIgniter\Database\Seeder;
use Faker\Factory;

class UserSeeder extends Seeder
{
	private const COUNT = [
		'superadmin' => 1,
		'admin'      => 2,
		'editor'     => 3,
		'author'     => 24,
		'user'       => 100,
	];

	private const DEFAULT_PASSWORD = 'Password@123';

	public function run(): void
	{
		$faker = Factory::create();
		$now   = date('Y-m-d H:i:s');

		$allAccounts = array_merge(
			$this->namedAccounts(),
			$this->randomAccounts($faker, 'author', self::COUNT['author']),
			$this->randomAccounts($faker, 'user', self::COUNT['user'])
		);

		$this->db->transStart();
		$userIdMap = $this->insertUsers($allAccounts, $now);
		$this->insertIdentities($allAccounts, $userIdMap, $now);
		$this->insertGroups($allAccounts, $userIdMap, $now);
		$this->db->transComplete();

		$this->printSummary($allAccounts);
	}

	private function namedAccounts(): array
	{
		return [
			['username' => 'superadmin', 'email' => 'superadmin@example.com', 'group' => 'superadmin'],
			['username' => 'admin', 'email' => 'admin@example.com', 'group' => 'admin'],
			['username' => 'ademin', 'email' => 'ademin@example.com', 'group' => 'admin'],
			['username' => 'editor', 'email' => 'editor@example.com', 'group' => 'editor'],
			['username' => 'reviewer', 'email' => 'reviewer@example.com', 'group' => 'editor'],
			['username' => 'librarian', 'email' => 'librarian@example.com', 'group' => 'editor'],
		];
	}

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

	private function insertUsers(array $accounts, string $now): array
	{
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

		$usernames = array_column($accounts, 'username');
		$inserted  = $this->db->table('users')->select('id, username')->whereIn('username', $usernames)->get()->getResultArray();

		return array_column($inserted, 'id', 'username');
	}

	private function insertIdentities(array $accounts, array $userIdMap, string $now): void
	{
		$hashedPassword = password_hash(self::DEFAULT_PASSWORD, PASSWORD_DEFAULT);
		$rows = [];
		foreach ($accounts as $acc) {
			$userId = $userIdMap[$acc['username']] ?? null;
			if ($userId === null) continue;

			$rows[] = [
				'user_id'      => $userId,
				'type'         => 'email_password',
				'name'         => 'default',
				'secret'       => $acc['email'],
				'secret2'      => $hashedPassword,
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

	private function insertGroups(array $accounts, array $userIdMap, string $now): void
	{
		$rows = [];
		foreach ($accounts as $acc) {
			$userId = $userIdMap[$acc['username']] ?? null;
			if ($userId === null) continue;

			$rows[] = [
				'user_id'    => $userId,
				'group'      => $acc['group'],
				'created_at' => $now,
			];
		}
		$this->db->table('auth_groups_users')->insertBatch($rows);
	}

	private function printSummary(array $accounts): void
	{
		$distribution = array_count_values(array_column($accounts, 'group'));
		CLI::write('  ✓ UserSeeder completed successfully!', 'green');
		foreach (self::COUNT as $group => $expected) {
			$actual = $distribution[$group] ?? 0;
			CLI::write(sprintf('    %-12s : %d accounts', $group, $actual));
		}
	}
}
