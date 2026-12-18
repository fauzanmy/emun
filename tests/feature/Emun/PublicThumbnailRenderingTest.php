<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Storage\StorageManager;
use App\Models\ItemFileModel;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Installer;
use Config\Storage;

/**
 * Public pages show only public thumbnails and never touch storage to do so.
 *
 * @internal
 */
final class PublicThumbnailRenderingTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $lockFile;
	private string $slug;
	private int $itemId;
	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->lockFile = sys_get_temp_dir() . '/emun-test-' . bin2hex(random_bytes(4)) . '.lock';
		touch($this->lockFile);

		$installer           = new Installer();
		$installer->lockFile = $this->lockFile;
		Factories::injectMock('config', 'Installer', $installer);

		// Nothing exists on this disk: rendering must not need any object.
		$config                                = new Storage();
		$config->disks['local']['root']        = sys_get_temp_dir() . '/emun-empty-' . bin2hex(random_bytes(4));
		$config->disks['local']['public_root'] = sys_get_temp_dir() . '/emun-empty-pub-' . bin2hex(random_bytes(4));
		Services::injectMock('storage', new StorageManager($config));

		// The shared view renderer keeps data between requests inside one test process.
		Services::resetSingle('renderer');

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();

		$this->db->table('collections')->insert([
			'created_by' => $this->userId,
			'name'       => 'Public',
			'slug'       => 'public-' . bin2hex(random_bytes(3)),
			'visibility' => 'public',
		]);
		$collectionId = (int) $this->db->insertID();

		$this->slug = 'item-' . bin2hex(random_bytes(3));
		$this->db->table('items')->insert([
			'ulid'          => strtoupper(bin2hex(random_bytes(13))),
			'created_by'    => $this->userId,
			'owner_id'      => $this->userId,
			'collection_id' => $collectionId,
			'title'         => 'Public item',
			'slug'          => $this->slug,
			'item_type'     => 'image',
			'status'        => 'published',
		]);
		$this->itemId = (int) $this->db->insertID();
	}

	protected function tearDown(): void
	{
		@unlink($this->lockFile);
		Factories::reset('config');
		Services::resetSingle('storage');

		parent::tearDown();
	}

	public function testPublicThumbnailIsRenderedOnHomeAndItemPage(): void
	{
		$this->addThumbnail('public');

		foreach (['/', 'items/' . $this->slug] as $uri) {
			Services::resetSingle('renderer');
			$result = $this->get($uri);
			$result->assertStatus(200);
			$this->assertStringContainsString('-s.webp', $result->getBody());
			$this->assertStringContainsString('300w', $result->getBody());
		}
	}

	public function testItemPageListsRelatedItemsFromTheSameCollection(): void
	{
		$collectionId = (int) $this->db->table('items')
			->where('id', $this->itemId)
			->get()
			->getRow()
			->collection_id;

		$this->db->table('items')->insert([
			'ulid'          => strtoupper(bin2hex(random_bytes(13))),
			'created_by'    => $this->userId,
			'owner_id'      => $this->userId,
			'collection_id' => $collectionId,
			'title'         => 'Sibling related item',
			'slug'          => 'sibling-' . bin2hex(random_bytes(3)),
			'item_type'     => 'image',
			'status'        => 'published',
		]);

		$body = $this->get('items/' . $this->slug)->getBody();

		$this->assertStringContainsString('Related Items', $body);
		$this->assertStringContainsString('Sibling related item', $body);
	}

	public function testItemPageUsesTheLargeVariantForOpenGraph(): void
	{
		$this->addThumbnail('public');

		$this->assertStringContainsString('-l.webp', $this->get('items/' . $this->slug)->getBody());
	}

	/**
	 * @dataProvider provideNonPublicAccess
	 */
	public function testNonPublicThumbnailIsNeverRenderedOnAPublicItem(string $access): void
	{
		$this->addThumbnail($access);

		foreach (['/', 'items/' . $this->slug] as $uri) {
			Services::resetSingle('renderer');
			$result = $this->get($uri);
			$result->assertStatus(200);
			$this->assertStringNotContainsString('0123456789abcdef', $result->getBody());
			$this->assertStringNotContainsString('/media/', $result->getBody());
		}
	}

	/** @return array<string, array{string}> */
	public static function provideNonPublicAccess(): array
	{
		return ['authenticated' => ['authenticated'], 'private' => ['private']];
	}

	public function testItemWithoutThumbnailStillRenders(): void
	{
		$this->get('items/' . $this->slug)->assertStatus(200);
		$this->get('/')->assertStatus(200);
	}

	public function testModelReturnsOnlyPublicThumbnails(): void
	{
		$model = new ItemFileModel();

		$this->addThumbnail('public');
		$this->db->table('items')->insert(['ulid' => strtoupper(bin2hex(random_bytes(13))), 'created_by' => $this->userId, 'owner_id' => $this->userId, 'title' => 'Other', 'slug' => 'other-' . bin2hex(random_bytes(3)), 'item_type' => 'image', 'status' => 'published']);
		$other = (int) $this->db->insertID();
		$this->addThumbnail('private', $other);

		$found = $model->findPublicThumbnails([$this->itemId, $other]);

		$this->assertSame([$this->itemId], array_keys($found));
		$this->assertNull($model->findPublicThumbnail($other));
		$this->assertSame([], $model->findPublicThumbnails([]));
	}

	// ------------------------------------------------------------------

	private function addThumbnail(string $access, ?int $itemId = null): void
	{
		$variants = [];

		foreach (['s' => ['small', 300], 'm' => ['medium', 600], 'l' => ['large', 1200]] as $suffix => [$name, $width]) {
			$variants[$name] = [
				'path'   => 'thumbnails/2026/12/0123456789abcdef0123456789abcdef-' . $suffix . '.webp',
				'width'  => $width,
				'height' => intdiv($width, 2),
				'size'   => 100,
			];
		}

		(new ItemFileModel())->insert([
			'item_id'       => $itemId ?? $this->itemId,
			'kind'          => 'thumbnail',
			'original_name' => 'thumb.webp',
			'stored_name'   => 'thumb.webp',
			'mime_type'     => 'image/webp',
			'size'          => 100,
			'access'        => $access,
			'disk'          => 'local',
			'path'          => $variants['large']['path'],
			'metadata'      => json_encode(['source' => 'generated', 'owner_id' => $this->userId, 'variants' => $variants]),
		]);
	}
}
