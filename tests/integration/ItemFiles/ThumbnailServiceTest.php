<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * @internal
 */
final class ThumbnailServiceTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private StorageManager $storage;
	private ThumbnailService $service;
	private int $userId;
	private int $itemA;
	private int $itemB;
	private int $itemC;

	protected function setUp(): void
	{
		parent::setUp();

		$this->ensureSchema();

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();

		$this->itemA = $this->createItem();
		$this->itemB = $this->createItem();
		$this->itemC = $this->createItem();

		$this->base = sys_get_temp_dir() . '/emun-thumb-' . bin2hex(random_bytes(4));

		$config                                 = new Storage();
		$config->disks['local']['root']         = $this->base . '/protected';
		$config->disks['local']['public_root']  = $this->base . '/public';

		$this->storage = new StorageManager($config);
		$this->service = new ThumbnailService($this->storage);
	}

	/**
	 * Some older tests drop item_files and leave a different table behind;
	 * rebuild the real schema when it is missing.
	 */
	private function ensureSchema(): void
	{
		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Metadata shape
	// ------------------------------------------------------------------

	public function testBuildMetadataAcceptsValidShape(): void
	{
		$metadata = ThumbnailService::buildMetadata('manual', 5, $this->variants('a'));

		$this->assertSame('manual', $metadata['source']);
		$this->assertSame(5, $metadata['owner_id']);
		$this->assertNull($metadata['source_file_id']);
		$this->assertCount(2, ThumbnailService::objectPaths($metadata));
	}

	#[DataProvider('invalidMetadata')]
	public function testBuildMetadataRejectsInvalidShape(string $source, int $owner, array $variants): void
	{
		$this->expectException(InvalidArgumentException::class);

		ThumbnailService::buildMetadata($source, $owner, $variants);
	}

	public static function invalidMetadata(): iterable
	{
		$ok = ['path' => 'thumbnails/2026/12/x.webp', 'width' => 10, 'height' => 10, 'size' => 10];

		yield 'unknown source'  => ['upload', 1, ['small' => $ok]];
		yield 'no owner'        => ['manual', 0, ['small' => $ok]];
		yield 'no variants'     => ['manual', 1, []];
		yield 'outside prefix'  => ['manual', 1, ['small' => ['path' => 'images/x.webp'] + $ok]];
		yield 'traversal'       => ['manual', 1, ['small' => ['path' => 'thumbnails/../x.webp'] + $ok]];
		yield 'duplicate path'  => ['manual', 1, ['small' => $ok, 'large' => $ok]];
		yield 'bad dimension'   => ['manual', 1, ['small' => ['width' => 0] + $ok]];
	}

	// ------------------------------------------------------------------
	// Registering and reusing
	// ------------------------------------------------------------------

	public function testRegisterStoresOneRowWithSharedMetadata(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');

		$row = (new ItemFileModel())->find($asset['id']);

		$this->assertSame('thumbnail', $row['kind']);
		$this->assertSame($asset['path'], $row['path']);
		$this->assertSame('local', $row['disk']);
		$this->assertSame('private', $row['access']);
		$this->assertSame(1, $this->service->usageCount($asset['path']));
		$this->assertSame(
			$asset['metadata'],
			ItemFileModel::decodeMetadata($row['metadata'])
		);
	}

	public function testRegisterRejectsRowPathOutsideVariants(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->service->register(
			$this->itemA,
			$this->rowFields('thumbnails/2026/12/other.webp'),
			ThumbnailService::buildMetadata('manual', $this->userId, $this->variants('a'))
		);
	}

	public function testReuseAddsOneRowAndWritesNothing(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');
		$before = $this->listFiles($this->base);

		$id = $this->service->reuse($this->itemB, $asset['id']);

		$this->assertSame($before, $this->listFiles($this->base));
		$this->assertSame(2, $this->service->usageCount($asset['path']));

		$copy = (new ItemFileModel())->find($id);
		$this->assertSame($this->itemB, (int) $copy['item_id']);
		$this->assertSame($asset['path'], $copy['path']);
		$this->assertSame(
			$asset['metadata'],
			ItemFileModel::decodeMetadata($copy['metadata'])
		);
	}

	public function testReuseIsIdempotent(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');

		$first  = $this->service->reuse($this->itemB, $asset['id']);
		$second = $this->service->reuse($this->itemB, $asset['id']);

		$this->assertSame($first, $second);
		$this->assertSame(2, $this->service->usageCount($asset['path']));
	}

	public function testReuseRejectsNonThumbnailSource(): void
	{
		$original = (int) (new ItemFileModel())->insert([
			'item_id'       => $this->itemA,
			'kind'          => 'original',
			'original_name' => 'a.jpg',
			'stored_name'   => 'a.jpg',
			'disk'          => 'local',
			'path'          => 'images/2026/12/a.jpg',
		]);

		$this->expectException(RuntimeException::class);

		$this->service->reuse($this->itemB, $original);
	}

	// ------------------------------------------------------------------
	// Changing every row of a path
	// ------------------------------------------------------------------

	public function testUpdateMetadataChangesEveryRowOfThePath(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');
		$this->service->reuse($this->itemB, $asset['id']);
		$other = $this->createAsset($this->itemC, 'z');

		$this->service->updateMetadata($asset['path'], ['owner_id' => 99]);

		foreach ($this->service->rows($asset['path']) as $row) {
			$this->assertSame(99, ItemFileModel::decodeMetadata($row['metadata'])['owner_id']);
		}

		$untouched = $this->service->rows($other['path'])[0];
		$this->assertSame($this->userId, ItemFileModel::decodeMetadata($untouched['metadata'])['owner_id']);
	}

	public function testUpdateMetadataRejectsInvalidResult(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');

		$this->expectException(InvalidArgumentException::class);

		$this->service->updateMetadata($asset['path'], ['variants' => []]);
	}

	public function testSetAccessMovesEveryObjectAndUpdatesEveryRow(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');
		$this->service->reuse($this->itemB, $asset['id']);

		$this->service->setAccess($asset['path'], 'public');

		foreach ($asset['paths'] as $path) {
			$this->assertFileExists($this->base . '/public/' . $path);
			$this->assertFileDoesNotExist($this->base . '/protected/' . $path);
		}
		foreach ($this->service->rows($asset['path']) as $row) {
			$this->assertSame('public', $row['access']);
		}

		$this->service->setAccess($asset['path'], 'authenticated');

		foreach ($asset['paths'] as $path) {
			$this->assertFileExists($this->base . '/protected/' . $path);
			$this->assertFileDoesNotExist($this->base . '/public/' . $path);
		}
		foreach ($this->service->rows($asset['path']) as $row) {
			$this->assertSame('authenticated', $row['access']);
		}
	}

	public function testSetAccessRestoresMovedObjectsWhenOneFails(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');

		// Remove the second object so that moving it fails.
		unlink($this->base . '/protected/' . $asset['paths'][1]);

		try {
			$this->service->setAccess($asset['path'], 'public');
			$this->fail('Expected RuntimeException.');
		} catch (RuntimeException) {
			// Expected.
		}

		$this->assertFileExists($this->base . '/protected/' . $asset['paths'][0]);
		$this->assertFileDoesNotExist($this->base . '/public/' . $asset['paths'][0]);
		$this->assertSame('private', $this->service->rows($asset['path'])[0]['access']);
	}

	public function testSetAccessRejectsUnknownLevel(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');

		$this->expectException(InvalidArgumentException::class);

		$this->service->setAccess($asset['path'], 'everyone');
	}

	// ------------------------------------------------------------------
	// Deleting
	// ------------------------------------------------------------------

	public function testReleaseKeepsFilesWhileAnotherRowUsesThePath(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');
		$copy  = $this->service->reuse($this->itemB, $asset['id']);

		$this->assertFalse($this->service->release($asset['id']));
		$this->assertSame(1, $this->service->usageCount($asset['path']));
		foreach ($asset['paths'] as $path) {
			$this->assertFileExists($this->base . '/protected/' . $path);
		}

		$this->assertTrue($this->service->release($copy));
		foreach ($asset['paths'] as $path) {
			$this->assertFileDoesNotExist($this->base . '/protected/' . $path);
		}
	}

	public function testReleaseCountsRowsOfSoftDeletedItems(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');
		$this->service->reuse($this->itemB, $asset['id']);

		$this->db->table('items')
			->where('id', $this->itemB)
			->update(['deleted_at' => date('Y-m-d H:i:s')]);

		$this->assertFalse($this->service->release($asset['id']));
		$this->assertFileExists($this->base . '/protected/' . $asset['paths'][0]);
	}

	public function testDeleteAssetRemovesAllRowsAndFilesButNotOriginals(): void
	{
		$asset = $this->createAsset($this->itemA, 'a');
		$this->service->reuse($this->itemB, $asset['id']);

		$originalId = (int) (new ItemFileModel())->insert([
			'item_id'       => $this->itemA,
			'kind'          => 'original',
			'original_name' => 'a.jpg',
			'stored_name'   => 'a.jpg',
			'disk'          => 'local',
			'path'          => 'images/2026/12/a.jpg',
		]);
		$this->write('images/2026/12/a.jpg');

		$items = $this->service->deleteAsset($asset['path']);

		$this->assertEqualsCanonicalizing([$this->itemA, $this->itemB], $items);
		$this->assertSame(0, $this->service->usageCount($asset['path']));
		foreach ($asset['paths'] as $path) {
			$this->assertFileDoesNotExist($this->base . '/protected/' . $path);
		}
		$this->seeInDatabase('item_files', ['id' => $originalId]);
		$this->assertFileExists($this->base . '/protected/images/2026/12/a.jpg');
	}

	public function testDeleteAssetOfUnknownPathReturnsEmptyList(): void
	{
		$this->assertSame([], $this->service->deleteAsset('thumbnails/2026/12/none.webp'));
	}

	// ------------------------------------------------------------------
	// Permissions
	// ------------------------------------------------------------------

	public function testMediaPermissionsFollowTheAgreedMatrix(): void
	{
		$config = new \Config\AuthGroups();

		$this->assertArrayHasKey('media.view', $config->permissions);
		$this->assertArrayHasKey('media.use', $config->permissions);
		$this->assertArrayHasKey('media.manage.all', $config->permissions);

		foreach (['superadmin', 'admin', 'editor'] as $group) {
			$this->assertEqualsCanonicalizing(
				['media.view', 'media.use', 'media.manage.all'],
				$this->mediaPermissions($config, $group),
				$group
			);
		}

		$this->assertEqualsCanonicalizing(['media.view', 'media.use'], $this->mediaPermissions($config, 'author'));
		$this->assertSame([], $this->mediaPermissions($config, 'user'));
	}

	/**
	 * @return list<string>
	 */
	private function mediaPermissions(\Config\AuthGroups $config, string $group): array
	{
		return array_values(array_filter(
			$config->matrix[$group] ?? [],
			static fn (string $permission): bool => str_starts_with($permission, 'media.')
		));
	}

	// ------------------------------------------------------------------
	// Helpers
	// ------------------------------------------------------------------

	private function createItem(): int
	{
		$this->db->table('items')->insert([
			'ulid'       => strtoupper(bin2hex(random_bytes(13))),
			'created_by' => $this->userId,
			'owner_id'   => $this->userId,
			'title'      => 'Test item',
			'slug'       => 'test-' . bin2hex(random_bytes(4)),
			'item_type'  => 'image',
			'status'     => 'draft',
		]);

		return (int) $this->db->insertID();
	}

	/**
	 * @return array<string, array{path:string, width:int, height:int, size:int}>
	 */
	private function variants(string $name): array
	{
		return [
			'small' => [
				'path'   => 'thumbnails/2026/12/' . $name . '-s.webp',
				'width'  => 150,
				'height' => 150,
				'size'   => 100,
			],
			'large' => [
				'path'   => 'thumbnails/2026/12/' . $name . '-l.webp',
				'width'  => 1024,
				'height' => 768,
				'size'   => 900,
			],
		];
	}

	/**
	 * @return array{path:string, original_name:string, mime_type:string, extension:string, file_size:int, checksum:string}
	 */
	private function rowFields(string $path): array
	{
		return [
			'path'          => $path,
			'original_name' => 'cover.jpg',
			'mime_type'     => 'image/webp',
			'extension'     => 'webp',
			'file_size'     => 900,
			'checksum'      => hash('sha256', $path),
		];
	}

	/**
	 * Write the variant files, then register the asset for an item.
	 *
	 * @return array{id:int, path:string, paths:list<string>, metadata:array<string, mixed>}
	 */
	private function createAsset(int $itemId, string $name): array
	{
		$variants = $this->variants($name);
		$metadata = ThumbnailService::buildMetadata('manual', $this->userId, $variants);
		$paths    = ThumbnailService::objectPaths($metadata);

		foreach ($paths as $path) {
			$this->write($path);
		}

		$representative = $variants['large']['path'];
		$id             = $this->service->register($itemId, $this->rowFields($representative), $metadata);

		return ['id' => $id, 'path' => $representative, 'paths' => $paths, 'metadata' => $metadata];
	}

	private function write(string $path): void
	{
		$stream = fopen('php://memory', 'rb+');
		fwrite($stream, 'fake-image');
		rewind($stream);
		$this->storage->disk('local')->writeStream($path, $stream);
		fclose($stream);
	}

	/**
	 * @return list<string>
	 */
	private function listFiles(string $dir): array
	{
		if (! is_dir($dir)) {
			return [];
		}

		$files = [];
		foreach (new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)
		) as $entry) {
			if ($entry->isFile()) {
				$files[] = $entry->getPathname();
			}
		}
		sort($files);

		return $files;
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
