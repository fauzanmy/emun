<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Config\Factories;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Installer;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Smoke test: dashboard item pages render for each role without errors.
 *
 * Catches wiring mistakes in ItemController (constructor dependencies,
 * removed methods, missing view data) that unit tests of the extracted
 * services cannot see. GET only: the global CSRF filter is active.
 *
 * @internal
 */
final class ItemPagesSmokeTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;   // run all migrations (App + Shield)
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $lockFile;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		// Pretend Emun is installed without touching the real lock file.
		$this->lockFile = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4)) . '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;

		Factories::injectMock('config', 'Installer', $installer);
	}

	protected function tearDown(): void
	{
		@unlink($this->lockFile);
		Factories::reset('config');

		parent::tearDown();
	}

	/*
	|--------------------------------------------------------------------------
	| Fixtures
	|--------------------------------------------------------------------------
	*/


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


	private function createItem(int $ownerId): int
	{
		$ulid = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert([
			'ulid'            => $ulid,
			'created_by'      => $ownerId,
			'owner_id'        => $ownerId,
			'title'           => 'Smoke item',
			'slug'            => 'smoke-' . strtolower($ulid),
			'item_type'       => 'document',
			'metadata_schema' => 'general',
		]);

		$id = (int) $this->db->insertID();

		$this->db->table('item_counters')->insert(['item_id' => $id]);

		return $id;
	}

	private function assertPageRenders(User $user, string $path): \CodeIgniter\Test\TestResponse
	{
		$result = $this->actingAs($user)->get($path);

		$this->assertTrue(
			$result->isOK(),
			sprintf('GET /%s returned HTTP %d.', $path, $result->response()->getStatusCode())
		);

		return $result;
	}

	/*
	|--------------------------------------------------------------------------
	| Tests
	|--------------------------------------------------------------------------
	*/

	/**
	 * @return iterable<string, array{0: string}>
	 */
	public static function provideRoles(): iterable
	{
		yield 'superadmin' => ['superadmin'];
		yield 'admin'      => ['admin'];
		yield 'editor'     => ['editor'];
		yield 'author'     => ['author'];
	}

	#[DataProvider('provideRoles')]
	public function testItemPagesRenderForOwnItem(string $group): void
	{
		$user   = $this->createUser($group);
		$itemId = $this->createItem((int) $user->id);

		foreach ([
			'dash',
			'dash/items',
			'dash/items?status=draft',
			'dash/items/create',
			'dash/items/' . $itemId . '/edit',
		] as $path) {
			$this->assertPageRenders($user, $path);
		}

		$this->assertPageRenders($user, 'dash/items/' . $itemId)
			->assertSee('Smoke item');
	}

	/**
	 * @return iterable<string, array{0: string}>
	 */
	public static function provideBatchUploadRoles(): iterable
	{
		yield 'superadmin' => ['superadmin'];
		yield 'admin'      => ['admin'];
		yield 'editor'     => ['editor'];
	}

	#[DataProvider('provideBatchUploadRoles')]
	public function testBatchUploadPageRenders(string $group): void
	{
		$this->assertPageRenders($this->createUser($group), 'dash/items/upload');
	}

	public function testStaffCanOpenAnotherUsersItem(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $owner->id);

		$this->assertPageRenders($editor, 'dash/items/' . $itemId);
		$this->assertPageRenders($editor, 'dash/items/' . $itemId . '/edit');
	}
}