<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Installer;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * The Media Gallery and its picker must never reveal a thumbnail the user
 * may not read (contract: the media picker must not leak private media).
 *
 * @internal
 */
final class MediaGalleryTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $lockFile;
	private string $base;
	private StorageManager $storage;
	private ThumbnailService $thumbnails;
	private User $alice;
	private User $bob;
	private User $manager;
	/** @var array<string, int> */
	private array $assets = [];

	protected function setUp(): void
	{
		parent::setUp();

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_files', 'items', 'collections'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->lockFile = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4)) . '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;
		Factories::injectMock('config', 'Installer', $installer);

		$this->base = sys_get_temp_dir() . '/emun-gallery-' . bin2hex(random_bytes(4));

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';
		$this->storage = new StorageManager($config);
		Services::injectMock('storage', $this->storage);
		$this->thumbnails = new ThumbnailService($this->storage);

		$this->alice   = $this->createUser('author');
		$this->bob     = $this->createUser('author');
		$this->manager = $this->createUser('editor');

		// Alice owns one asset of each visibility, each on its own item
		// (an item has one thumbnail).
		foreach (['public', 'authenticated', 'private'] as $access) {
			$this->db->table('items')->insert([
				'ulid' => strtoupper(bin2hex(random_bytes(13))), 'created_by' => $this->alice->id, 'owner_id' => $this->alice->id,
				'title' => 'Secret project', 'slug' => 'item-' . bin2hex(random_bytes(3)), 'item_type' => 'image', 'status' => 'draft',
			]);

			$this->assets[$access] = $this->createAsset((int) $this->db->insertID(), $access, $access . '.jpg');
		}
	}

	protected function tearDown(): void
	{
		@unlink($this->lockFile);
		Factories::reset('config');
		Services::resetSingle('storage');

		if (auth()->loggedIn()) {
			auth()->logout();
		}

		Services::resetSingle('auth');
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	/** @return list<string> names listed in a catalog response */
	private function names(string $uri, User $user): array
	{
		Services::resetSingle('renderer');
		$body = $this->actingAs($user)->get($uri)->getBody();

		return array_values(array_filter(
			['public.jpg', 'authenticated.jpg', 'private.jpg'],
			static fn (string $name): bool => str_contains($body, $name)
		));
	}

	public function testOwnerSeesEverythingTheyOwn(): void
	{
		$this->assertEqualsCanonicalizing(
			['public.jpg', 'authenticated.jpg', 'private.jpg'],
			$this->names('dash/media', $this->alice)
		);
	}

	public function testAnotherUserNeverSeesAPrivateAsset(): void
	{
		$expected = ['public.jpg', 'authenticated.jpg'];

		$this->assertEqualsCanonicalizing($expected, $this->names('dash/media', $this->bob));
		$this->assertEqualsCanonicalizing($expected, $this->names('dash/media/picker', $this->bob));
	}

	public function testMediaManagerSeesEveryAsset(): void
	{
		$this->assertCount(3, $this->names('dash/media', $this->manager));
		$this->assertCount(3, $this->names('dash/media/picker', $this->manager));
	}

	public function testGalleryNeverShowsItemTitles(): void
	{
		Services::resetSingle('renderer');
		$body = $this->actingAs($this->alice)->get('dash/media')->getBody();

		$this->assertStringNotContainsString('Secret project', $body);
	}

	public function testDetailOfAnUnseenAssetLooksMissing(): void
	{
		$get = fn (string $uri): int => $this->statusOf(fn () => $this->actingAs($this->bob)->get($uri));

		$this->assertSame(404, $get('dash/media/' . $this->assets['private']));
		$this->assertSame(404, $get('dash/media/999999'));
		$this->assertSame(200, $get('dash/media/' . $this->assets['public']));
	}

	public function testOnlyTheOwnerOrAManagerCanChangeOrDelete(): void
	{
		$id = $this->assets['public'];

		// Bob can see it but not manage it: the response is a 404, like an unseen asset.
		$this->assertSame(404, $this->submit('dash/media/' . $id . '/delete', $this->bob));
		$this->assertSame(404, $this->submit('dash/media/' . $id . '/access', $this->bob, ['access' => 'private']));

		$this->assertSame('public', (new ItemFileModel())->find($id)['access']);
	}

	public function testUserWithoutMediaPermissionIsRefused(): void
	{
		$user = $this->createUser('user');

		$this->assertNotSame(200, $this->actingAs($user)->get('dash/media')->response()->getStatusCode());
		$this->assertNotSame(200, $this->actingAs($user)->get('dash/media/picker')->response()->getStatusCode());
	}

	public function testChangingVisibilityMovesTheObjectsAndKeepsTheRowCount(): void
	{
		$id = $this->assets['public'];

		$this->assertSame(302, $this->submit('dash/media/' . $id . '/access', $this->alice, ['access' => 'private']));

		$this->assertSame('private', (new ItemFileModel())->find($id)['access']);
		$this->assertSame(1, $this->db->table('item_files')->where('kind', 'thumbnail')->where('access', 'private')->where('id', $id)->countAllResults());
	}

	public function testUploadFormOffersThumbnailKind(): void
	{
		$itemId = (int) $this->db->table('items')->get()->getRow()->id;

		Services::resetSingle('renderer');
		$body = $this->actingAs($this->alice)->get('dash/items/' . $itemId . '/files/create')->getBody();

		$this->assertStringContainsString('<option value="thumbnail">', $body);
	}

	public function testThumbnailUploadWithoutAValidImageChangesNothing(): void
	{
		$itemId = (int) $this->db->table('items')->get()->getRow()->id;
		$before = $this->db->table('item_files')->where('kind', 'thumbnail')->countAllResults();

		$this->assertSame(302, $this->submit('dash/items/' . $itemId . '/files', $this->alice, ['kind' => 'thumbnail', 'access' => 'public']));
		$this->assertSame($before, $this->db->table('item_files')->where('kind', 'thumbnail')->countAllResults());
	}

	public function testDeleteRemovesTheAssetAndItsFiles(): void
	{
		$id   = $this->assets['authenticated'];
		$path = (new ItemFileModel())->find($id)['path'];

		$this->assertSame(302, $this->submit('dash/media/' . $id . '/delete', $this->alice));

		$this->assertNull((new ItemFileModel())->find($id));
		$this->assertFalse($this->storage->disk()->exists($path));
	}

	public function testOwnerCannotChangeOrDeleteAnAssetUsedByALockedItem(): void
	{
		$id   = $this->assets['public'];
		$path = (new ItemFileModel())->find($id)['path'];
		$this->lockItemOf($id);

		$this->assertSame(302, $this->submit('dash/media/' . $id . '/delete', $this->alice));
		$this->assertSame(302, $this->submit('dash/media/' . $id . '/access', $this->alice, ['access' => 'private']));

		$this->assertSame('public', (new ItemFileModel())->find($id)['access'] ?? null);
		$this->assertTrue($this->storage->disk()->exists($path));

		Services::resetSingle('renderer');
		$body = $this->actingAs($this->alice)->get('dash/media/' . $id)->getBody();
		$this->assertStringContainsString('A locked item uses this thumbnail', $body);
		$this->assertStringNotContainsString('Save visibility', $body);
	}

	public function testLockAlsoProtectsAnAssetReachedThroughAnotherItem(): void
	{
		$lockedItem = (int) (new ItemFileModel())->find($this->assets['private'])['item_id'];
		$this->thumbnails->reuse($lockedItem, $this->assets['public']);
		$this->lockItemOf($this->assets['private']);

		$this->submit('dash/media/' . $this->assets['public'] . '/delete', $this->alice);

		$this->assertNotNull((new ItemFileModel())->find($this->assets['public']));
	}

	public function testMediaManagerIsNotBoundByTheLock(): void
	{
		$id = $this->assets['public'];
		$this->lockItemOf($id);

		$this->assertSame(302, $this->submit('dash/media/' . $id . '/delete', $this->manager));
		$this->assertNull((new ItemFileModel())->find($id));
	}

	public function testDetailPageStatesTheUsageCountBeforeDeleting(): void
	{
		Services::resetSingle('renderer');
		$body = $this->actingAs($this->alice)->get('dash/media/' . $this->assets['public'])->getBody();

		$this->assertStringContainsString('used by', strtolower($body));
		$this->assertStringContainsString('Original files are', $body);
	}

	// ------------------------------------------------------------------

	private function lockItemOf(int $fileId): void
	{
		$this->db->table('items')
			->where('id', (int) (new ItemFileModel())->find($fileId)['item_id'])
			->update(['is_locked' => true]);
	}

	/** @param array<string, string> $data */
	private function submit(string $uri, User $user, array $data = []): int
	{
		$security = service('security');
		$data[$security->getTokenName()] = $security->getHash();

		return $this->statusOf(fn () => $this->actingAs($user)->post($uri, $data));
	}

	/** Status of a request; a thrown "page not found" counts as 404. */
	private function statusOf(callable $request): int
	{
		try {
			return $request()->response()->getStatusCode();
		} catch (\CodeIgniter\Exceptions\PageNotFoundException) {
			return 404;
		}
	}

	private function createAsset(int $itemId, string $access, string $name): int
	{
		$tmp   = $this->base . '/in-' . $name;
		@mkdir($this->base, 0775, true);
		$image = imagecreatetruecolor(300, 200);
		imagejpeg($image, $tmp);
		imagedestroy($image);

		return $this->thumbnails->createFromUpload($itemId, $tmp, $name, (int) $this->alice->id, $access);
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

	private function removeDirectory(string $dir): void
	{
		if (! is_dir($dir)) {
			return;
		}

		foreach (new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		) as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}

		rmdir($dir);
	}
}
