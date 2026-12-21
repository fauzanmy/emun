<?php

declare(strict_types=1);

namespace Tests\Support;

use CodeIgniter\Config\Factories;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\TestResponse;
use Config\Installer;

/**
 * Shared setup and fixtures for dashboard item feature tests.
 *
 * Use together with DatabaseTestTrait, FeatureTestTrait and
 * AuthenticationTesting on a CIUnitTestCase.
 */
trait ItemFeatureFixtures
{
	private string $lockFile;

	protected function setUpItemFixtures(): void
	{
		foreach ([
			'item_likes',
			'item_tags',
			'item_files',
			'item_counters',
			'items',
			'tags',
			'collections',
			'users',
		] as $table) {
			$this->db->table($table)->emptyTable();
		}

		// Pretend Emun is installed without touching the real lock file.
		$this->lockFile = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4)) . '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;

		Factories::injectMock('config', 'Installer', $installer);
	}

	protected function tearDownItemFixtures(): void
	{
		@unlink($this->lockFile);
		Factories::reset('config');
	}

	private function createUser(string $group): User
	{
		$users = auth()->getProvider();
		$name  = $group . '-' . bin2hex(random_bytes(3));

		$users->save(new User([
			'username' => $name,
			'email'    => $name . '@example.test',
			'password' => 'Correct-Horse-Battery-1',
		]));

		$user = $users->findById($users->getInsertID());
		$user->activate();

		$user = $users->findById($user->id);
		$user->addGroup($group);

		return $users->findById($user->id);
	}

	private function createCollection(int $createdBy): int
	{
		$suffix = bin2hex(random_bytes(4));

		$this->db->table('collections')->insert([
			'created_by' => $createdBy,
			'name'       => 'Collection ' . $suffix,
			'slug'       => 'collection-' . $suffix,
			'visibility' => 'public',
		]);

		return (int) $this->db->insertID();
	}

	private function createTag(string $name): int
	{
		$this->db->table('tags')->insert([
			'name' => $name,
			'slug' => strtolower($name) . '-' . bin2hex(random_bytes(3)),
		]);

		return (int) $this->db->insertID();
	}

	/**
	 * @param array<string, mixed> $overrides
	 */
	private function createItem(int $ownerId, array $overrides = []): int
	{
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert(array_merge([
			'ulid'            => $ulid,
			'created_by'      => $ownerId,
			'owner_id'        => $ownerId,
			'title'           => 'Fixture item',
			'slug'            => 'fixture-' . strtolower($ulid),
			'item_type'       => 'document',
			'status'          => 'draft',
			'metadata_schema' => 'general',
		], $overrides));

		$id = (int) $this->db->insertID();

		$this->db->table('item_counters')->insert(['item_id' => $id]);

		return $id;
	}

	private function trashItem(int $id): void
	{
		$this->db->table('items')
			->where('id', $id)
			->update(['deleted_at' => date('Y-m-d H:i:s')]);
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function fetchItem(int $id): ?array
	{
		return $this->db->table('items')
			->where('id', $id)
			->get()
			->getRowArray();
	}

	/**
	 * @return list<int>
	 */
	private function fetchItemTagIds(int $itemId): array
	{
		$rows = $this->db->table('item_tags')
			->select('tag_id')
			->where('item_id', $itemId)
			->orderBy('tag_id', 'ASC')
			->get()
			->getResultArray();

		return array_map(static fn (array $row): int => (int) $row['tag_id'], $rows);
	}

	private function countItems(): int
	{
		return $this->db->table('items')->countAllResults();
	}

	/**
	 * POST as the given user with a valid CSRF token.
	 *
	 * @param array<string, mixed> $data
	 */
	private function postAs(User $user, string $path, array $data = []): TestResponse
	{
		$security = service('security');
		$data[$security->getTokenName()] = $security->getHash();

		return $this->actingAs($user)->post($path, $data);
	}

	/**
	 * Assert that the request ends in a 404, whether the framework
	 * rethrows PageNotFoundException in tests or renders it.
	 *
	 * @param array<string, mixed> $data
	 */
	private function assertPostNotFound(User $user, string $path, array $data = []): void
	{
		try {
			$response = $this->postAs($user, $path, $data);
		} catch (PageNotFoundException) {
			$this->addToAssertionCount(1);

			return;
		}

		$this->assertSame(
			404,
			$response->response()->getStatusCode(),
			sprintf('POST /%s should end in a 404.', $path)
		);
	}

	private function assertRedirectWithFlash(
		TestResponse $response,
		string $key,
		mixed $value = null
	): void {
		$this->assertTrue(
			$response->isRedirect(),
			sprintf('Expected a redirect, got HTTP %d.', $response->response()->getStatusCode())
		);

		$response->assertSessionHas($key, $value);
	}
}
