<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Media\MediaCleaner;
use App\Libraries\Media\MediaMigrator;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @internal
 */
final class MediaCleanerTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private StorageManager $storage;
	private MediaMigrator $migrator;
	private MediaCleaner $cleaner;
	private string $manifest;
	private int $itemId;
	private int $originalId;
	private int $publicThumbId;
	private int $privateThumbId;
	private string $originalPath = 'files/2026/12/report.pdf';
	private string $originalBody = "%PDF-1.4 fake body\n";

	protected function setUp(): void
	{
		parent::setUp();

		if (! extension_loaded('gd')) {
			$this->markTestSkipped('GD is required.');
		}

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->base = sys_get_temp_dir() . '/emun-migrate-' . bin2hex(random_bytes(4));
		mkdir($this->base, 0775, true);

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/a-protected';
		$config->disks['local']['public_root'] = $this->base . '/a-public';
		$config->disks['other']                = $config->disks['local'];
		$config->disks['other']['root']        = $this->base . '/b-protected';
		$config->disks['other']['public_root'] = $this->base . '/b-public';

		$this->storage  = new StorageManager($config);
		$this->migrator = new MediaMigrator($this->storage);
		$this->cleaner  = new MediaCleaner($this->storage);
		$this->manifest = $this->base . '/out/manifest.jsonl';

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$userId = (int) $this->db->insertID();

		$thumbnails = new ThumbnailService($this->storage);

		$this->itemId         = $this->createItem($userId);
		$this->publicThumbId  = $thumbnails->createFromUpload($this->itemId, $this->makeJpeg('p.jpg'), 'p.jpg', $userId, 'public');
		$itemB                = $this->createItem($userId);
		$this->privateThumbId = $thumbnails->createFromUpload($itemB, $this->makeJpeg('q.jpg'), 'q.jpg', $userId, 'private');

		$this->storage->disk('local')->writeStream(
			$this->originalPath,
			$this->stream($this->originalBody),
			['visibility' => 'private']
		);

		$this->db->table('item_files')->insert([
			'item_id' => $this->itemId, 'kind' => 'original', 'original_name' => 'report.pdf', 'stored_name' => 'report.pdf',
			'is_primary' => false, 'access' => 'private', 'disk' => 'local', 'path' => $this->originalPath,
			'mime_type' => 'application/pdf', 'extension' => 'pdf', 'file_size' => strlen($this->originalBody),
			'checksum' => hash('sha256', $this->originalBody), 'created_at' => date('Y-m-d H:i:s'),
		]);
		$this->originalId = (int) $this->db->insertID();
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	public function testNothingIsDeletedWhileRowsStillPointAtTheSource(): void
	{
		$this->migrator->run('local', 'other', true, false, $this->manifest);

		$result = $this->cleaner->run([$this->manifest], true);

		$this->assertSame(0, $result['deleted']);
		$this->assertSame($result['entries'], $result['still_used']);
		$this->assertTrue($this->storage->disk('local')->exists($this->originalPath));
	}

	public function testDryRunDeletesNothingAndExecuteRemovesTheSwitchedSource(): void
	{
		$this->migrator->run('local', 'other', true, true, $this->manifest);

		$dry = $this->cleaner->run([$this->manifest], false);

		$this->assertGreaterThan(0, $dry['would_delete']);
		$this->assertSame(0, $dry['deleted']);
		$this->assertTrue($this->storage->disk('local')->exists($this->originalPath));

		$done = $this->cleaner->run([$this->manifest], true);

		$this->assertSame($dry['would_delete'], $done['deleted']);
		$this->assertSame([], $done['failed']);
		$this->assertFalse($this->storage->disk('local')->exists($this->originalPath));
		$this->assertTrue($this->storage->disk('other')->exists($this->originalPath));

		// A second run finds nothing left to do.
		$again = $this->cleaner->run([$this->manifest], true);
		$this->assertSame(0, $again['deleted']);
		$this->assertSame($again['entries'], $again['gone']);
	}

	public function testACopyThatNoLongerMatchesKeepsTheSource(): void
	{
		$this->migrator->run('local', 'other', true, true, $this->manifest);
		$this->storage->disk('other')->writeStream($this->originalPath, $this->stream('tampered'), ['visibility' => 'private']);

		$result = $this->cleaner->run([$this->manifest], true);

		$this->assertCount(1, $result['unverified']);
		$this->assertTrue($this->storage->disk('local')->exists($this->originalPath));
	}

	public function testThumbnailVariantsInMetadataCountAsUsed(): void
	{
		// Rows stay on "local" (no switch): even variants that only appear in
		// metadata must survive.
		$this->migrator->run('local', 'other', true, false, $this->manifest);

		$this->cleaner->run([$this->manifest], true);

		$row = (new ItemFileModel())->find($this->publicThumbId);

		foreach (ThumbnailService::objectPaths(ItemFileModel::decodeMetadata($row['metadata'])) as $path) {
			$this->assertTrue($this->storage->disk('local')->exists($path), $path);
		}
	}

	public function testImportManifestLinesAreDeletedOnlyWhenUnreferenced(): void
	{
		$old = 'images/2026/12/thumbnails/old-s.webp';
		$this->storage->disk('local')->writeStream($old, $this->stream('old'), ['visibility' => 'private']);

		@mkdir(dirname($this->manifest), 0775, true);
		file_put_contents($this->manifest, json_encode(['item_id' => 1, 'row_id' => 9, 'disk' => 'local', 'path' => $old, 'size' => 3, 'sha256' => hash('sha256', 'old')]) . "\n"
			. json_encode(['item_id' => 1, 'row_id' => 10, 'disk' => 'local', 'path' => $this->originalPath, 'size' => 1, 'sha256' => '']) . "\n");

		$result = $this->cleaner->run([$this->manifest], true);

		$this->assertSame(1, $result['deleted']);
		$this->assertSame(1, $result['still_used']);
		$this->assertFalse($this->storage->disk('local')->exists($old));
		$this->assertTrue($this->storage->disk('local')->exists($this->originalPath));
	}

	public function testAMissingManifestIsAnError(): void
	{
		$this->expectException(\InvalidArgumentException::class);

		$this->cleaner->run([$this->base . '/nope.jsonl'], false);
	}

	private function createItem(int $userId): int
	{
		$this->db->table('items')->insert([
			'ulid' => strtoupper(bin2hex(random_bytes(13))), 'created_by' => $userId, 'owner_id' => $userId,
			'title' => 'Item', 'slug' => 'item-' . bin2hex(random_bytes(3)), 'item_type' => 'document', 'status' => 'draft',
		]);

		return (int) $this->db->insertID();
	}

	private function makeJpeg(string $name): string
	{
		$path  = $this->base . '/' . $name;
		$image = imagecreatetruecolor(400, 300);
		imagejpeg($image, $path);
		imagedestroy($image);

		return $path;
	}

	/** @return resource */
	private function stream(string $body)
	{
		$stream = fopen('php://temp', 'w+b');
		fwrite($stream, $body);
		rewind($stream);

		return $stream;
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
