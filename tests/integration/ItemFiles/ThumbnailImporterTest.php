<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailImporter;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Models\ItemFileModel;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Data migration of v0.7.4 thumbnails. The fixtures copy the shape of a real
 * database: three generated variants per item, manual masters with their own
 * generated set, all on one disk.
 *
 * @internal
 */
final class ThumbnailImporterTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private string $manifest;
	private StorageManager $storage;
	private ThumbnailImporter $importer;
	private ThumbnailService $thumbnails;
	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
			$this->markTestSkipped('GD with WebP is required.');
		}

		if (! $this->db->tableExists('item_files')) {
			$this->regressDatabase();
			$this->migrateDatabase();
		}

		foreach (['item_files', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();

		$this->base     = sys_get_temp_dir() . '/emun-import-' . bin2hex(random_bytes(4));
		$this->manifest = $this->base . '/manifest.jsonl';
		mkdir($this->base, 0775, true);

		$config                                = new Storage();
		$config->default                       = 'local';
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';
		$config->disks['legacy']               = ['driver' => 'local', 'root' => $this->base . '/legacy'];

		$this->storage    = new StorageManager($config);
		$this->thumbnails = new ThumbnailService($this->storage);
		$this->importer   = new ThumbnailImporter($this->storage, $this->thumbnails);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Dry run
	// ------------------------------------------------------------------

	public function testDryRunPlansEverythingAndWritesNothing(): void
	{
		$a = $this->createItem();
		$this->createGeneratedSet($a, $this->createOriginal($a));
		$b = $this->createItem();
		$this->createManualWithSet($b);

		$objects = $this->stored();
		$rows    = $this->rowCount();

		$report = $this->importer->run(false, $this->manifest);

		$this->assertSame(2, $report['groups']);
		$this->assertSame(2, $report['skipped']);
		$this->assertSame(0, $report['failed']);
		$this->assertSame($objects, $this->stored());
		$this->assertSame($rows, $this->rowCount());
		$this->assertFileDoesNotExist($this->manifest);
	}

	// ------------------------------------------------------------------
	// Generated sets
	// ------------------------------------------------------------------

	public function testGeneratedSetBecomesOneAsset(): void
	{
		$item     = $this->createItem();
		$original = $this->createOriginal($item);
		$old      = $this->createGeneratedSet($item, $original);

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['migrated']);
		$this->assertSame(0, $report['failed']);

		$rows = $this->thumbnails->itemRows($item);
		$this->assertCount(1, $rows);

		$metadata = ItemFileModel::decodeMetadata($rows[0]['metadata']);
		$this->assertSame('generated', $metadata['source']);
		$this->assertSame($original, $metadata['source_file_id']);
		$this->assertSame($this->userId, $metadata['owner_id']);
		$this->assertSame(['large', 'medium', 'small'], array_keys($metadata['variants']));
		$this->assertSame($metadata['variants']['large']['path'], $rows[0]['path']);
		$this->assertMatchesRegularExpression('#^thumbnails/2026/12/[0-9a-f]{32}-l\.webp$#', $rows[0]['path']);
		$this->assertSame(800, $metadata['variants']['large']['width']);

		foreach ($metadata['variants'] as $variant) {
			$this->assertFileExists($this->base . '/public/' . $variant['path']);
		}

		// Old rows are replaced; old objects are kept for the cleanup.
		$this->assertSame(0, $this->oldRowCount());
		foreach ($old as $path) {
			$this->assertFileExists($this->base . '/protected/' . $path);
		}

		$this->assertCount(3, $this->manifestLines());
		$this->assertNotNull((new ItemFileModel())->find($original));
		$this->assertFileExists($this->base . '/protected/images/2026/12/' . $original . '.jpg');
	}

	public function testRunningTwiceChangesNothing(): void
	{
		$a = $this->createItem();
		$this->createGeneratedSet($a, $this->createOriginal($a));
		$b = $this->createItem();
		$this->createManualWithSet($b);
		$this->importer->run(true, $this->manifest);

		$objects = $this->stored();
		$rows    = $this->rowCount();
		$lines   = count($this->manifestLines());

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(0, $report['groups']);
		$this->assertSame(2, $report['already_migrated']);
		$this->assertSame($objects, $this->stored());
		$this->assertSame($rows, $this->rowCount());
		$this->assertCount($lines, $this->manifestLines());
	}

	// ------------------------------------------------------------------
	// Manual covers
	// ------------------------------------------------------------------

	public function testManualCoverBecomesAManualAssetAndItsMasterIsListedNotDeleted(): void
	{
		$item   = $this->createItem();
		$master = $this->createManualWithSet($item);

		$this->importer->run(true, $this->manifest);

		$rows     = $this->thumbnails->itemRows($item);
		$metadata = ItemFileModel::decodeMetadata($rows[0]['metadata']);

		$this->assertCount(1, $rows);
		$this->assertSame('manual', $metadata['source']);
		$this->assertNull($metadata['source_file_id']);
		$this->assertSame(0, $this->oldRowCount());

		$this->assertFileExists($this->base . '/protected/' . $master['path']);
		$this->assertContains($master['path'], array_column($this->manifestLines(), 'path'));
	}

	public function testItemsSharingOneMasterShareOneAsset(): void
	{
		$a      = $this->createItem();
		$b      = $this->createItem();
		$master = $this->createManualWithSet($a);

		// v0.7.4 reused the master and generated a second, duplicate set.
		$this->insertThumbnail($b, $master['path'], ['source' => 'manual'], 'image/jpeg', 'jpg');
		$masterB = (int) $this->db->insertID();
		$this->createGeneratedSet($b, $masterB);
		$this->db->table('item_files')->where('id', $masterB)->update(['path' => $master['path']]);

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['assets']);

		$rowA = $this->thumbnails->itemRows($a)[0];
		$rowB = $this->thumbnails->itemRows($b)[0];

		$this->assertSame($rowA['path'], $rowB['path']);
		$this->assertSame(2, $this->thumbnails->usageCount($rowA['path']));
		$this->assertSame(0, $this->oldRowCount());
		$this->assertCount(1, $this->thumbnailDirectoryFiles('large'));
	}

	public function testManualMasterWithoutVariantsGetsAGeneratedSet(): void
	{
		$item   = $this->createItem();
		$master = $this->createMaster($item);

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['generated']);

		$rows = $this->thumbnails->itemRows($item);
		$this->assertCount(1, $rows);
		$this->assertSame('manual', ItemFileModel::decodeMetadata($rows[0]['metadata'])['source']);
		$this->assertStringStartsWith('thumbnails/', $rows[0]['path']);
		$this->assertFileExists($this->base . '/protected/' . $master['path']);
	}

	// ------------------------------------------------------------------
	// Image items without a thumbnail
	// ------------------------------------------------------------------

	public function testImageItemWithoutThumbnailGetsOneFromItsPrimaryOriginal(): void
	{
		$image = $this->createItem('image');
		$orig  = $this->createOriginal($image);
		$doc   = $this->createItem('document');
		$this->createOriginal($doc);

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['generated']);
		$rows = $this->thumbnails->itemRows($image);
		$this->assertCount(1, $rows);
		$this->assertSame($orig, ItemFileModel::decodeMetadata($rows[0]['metadata'])['source_file_id']);
		$this->assertSame([], $this->thumbnails->itemRows($doc));
	}

	// ------------------------------------------------------------------
	// Safety
	// ------------------------------------------------------------------

	public function testMissingObjectBlocksTheGroupAndChangesNothing(): void
	{
		$item = $this->createItem();
		$old  = $this->createGeneratedSet($item, $this->createOriginal($item));
		unlink($this->base . '/protected/' . $old['medium']);

		$objects = $this->stored();
		$rows    = $this->rowCount();

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['failed']);
		$this->assertStringContainsString('missing in storage', $report['errors'][0]);
		$this->assertSame($objects, $this->stored());
		$this->assertSame($rows, $this->rowCount());
		$this->assertSame(3, $this->oldRowCount());
	}

	public function testChecksumMismatchRollsBackAndRemovesWhatWasCopied(): void
	{
		$item = $this->createItem();
		$old  = $this->createGeneratedSet($item, $this->createOriginal($item));
		$this->db->table('item_files')->where('path', $old['medium'])->update(['checksum' => str_repeat('0', 64)]);

		$objects = $this->stored();

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['failed']);
		$this->assertStringContainsString('differs from the database', $report['errors'][0]);
		$this->assertSame($objects, $this->stored(), 'Copied objects are removed again.');
		$this->assertSame(3, $this->oldRowCount());
	}

	public function testOneBrokenGroupDoesNotStopTheOthers(): void
	{
		$a = $this->createItem();
		$oldA = $this->createGeneratedSet($a, $this->createOriginal($a));
		unlink($this->base . '/protected/' . $oldA['small']);
		$b = $this->createItem();
		$this->createGeneratedSet($b, $this->createOriginal($b));

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(1, $report['failed']);
		$this->assertSame(1, $report['migrated']);
		$this->assertCount(1, $this->thumbnails->itemRows($b));
		$this->assertSame(3, $this->oldRowCount());
	}

	public function testObjectsOnAnotherDiskAreCopiedToTheDefaultDisk(): void
	{
		$item = $this->createItem();
		$old  = $this->createGeneratedSet($item, $this->createOriginal($item), 'legacy');

		$report = $this->importer->run(true, $this->manifest);

		$this->assertSame(0, $report['failed']);

		$row = $this->thumbnails->itemRows($item)[0];
		$this->assertSame('local', $row['disk']);
		$this->assertFileExists($this->base . '/public/' . $row['path']);

		foreach ($old as $path) {
			$this->assertFileExists($this->base . '/legacy/' . $path);
		}
	}

	public function testOnlyTheRequestedItemIsProcessed(): void
	{
		$a = $this->createItem();
		$this->createGeneratedSet($a, $this->createOriginal($a));
		$b = $this->createItem();
		$this->createGeneratedSet($b, $this->createOriginal($b));

		$this->importer->run(true, $this->manifest, $a);

		$this->assertStringStartsWith('thumbnails/', $this->thumbnails->itemRows($a)[0]['path']);
		$this->assertCount(3, $this->thumbnails->itemRows($b));
	}

	// ------------------------------------------------------------------
	// Fixtures
	// ------------------------------------------------------------------

	private function createItem(string $type = 'image'): int
	{
		$this->db->table('items')->insert([
			'ulid'       => strtoupper(bin2hex(random_bytes(13))),
			'created_by' => $this->userId,
			'owner_id'   => $this->userId,
			'title'      => 'Item',
			'slug'       => 'item-' . bin2hex(random_bytes(4)),
			'item_type'  => $type,
			'status'     => 'published',
		]);

		return (int) $this->db->insertID();
	}

	private function createOriginal(int $itemId): int
	{
		$id = $this->insertRow($itemId, 'original', 'pending', 'image/jpeg', 'jpg', null, true);
		$path = 'images/2026/12/' . $id . '.jpg';

		$this->db->table('item_files')->where('id', $id)->update(['path' => $path, 'stored_name' => $id . '.jpg']);
		$this->writeObject('local', $path, $this->jpeg(1600, 900));

		return $id;
	}

	/**
	 * A manual master with its own generated set, as v0.7.4 left it.
	 *
	 * @return array{id:int, path:string}
	 */
	private function createManualWithSet(int $itemId): array
	{
		$master = $this->createMaster($itemId);
		$this->createGeneratedSet($itemId, $master['id']);

		return $master;
	}

	/**
	 * @return array{id:int, path:string}
	 */
	private function createMaster(int $itemId): array
	{
		$hex  = bin2hex(random_bytes(16));
		$path = 'images/2026/12/' . $hex . '.jpg';
		$bytes = $this->jpeg(1600, 900);
		$this->writeObject('local', $path, $bytes);

		$id = $this->insertThumbnail($itemId, $path, ['source' => 'manual'], 'image/jpeg', 'jpg', $bytes);

		return ['id' => $id, 'path' => $path];
	}

	/**
	 * Three generated variants, as v0.7.4 stored them.
	 *
	 * @return array{small:string, medium:string, large:string}
	 */
	private function createGeneratedSet(int $itemId, int $sourceFileId, string $disk = 'local'): array
	{
		$hex   = bin2hex(random_bytes(16));
		$paths = [];

		foreach (['small' => ['s', 200], 'medium' => ['m', 400], 'large' => ['l', 800]] as $name => [$suffix, $width]) {
			$path  = 'images/2026/12/thumbnails/' . $hex . '-' . $suffix . '.webp';
			$bytes = $this->webp($width, (int) ($width * 9 / 16));
			$this->writeObject($disk, $path, $bytes);

			$this->insertThumbnail($itemId, $path, [
				'source'         => 'generated',
				'variant'        => $name,
				'source_file_id' => $sourceFileId,
				'width'          => $width,
				'height'         => (int) ($width * 9 / 16),
				'format'         => 'webp',
				'engine'         => 'gd',
			], 'image/webp', 'webp', $bytes, $disk);

			$paths[$name] = $path;
		}

		return $paths;
	}

	/**
	 * @param array<string, mixed> $metadata
	 */
	private function insertThumbnail(int $itemId, string $path, array $metadata, string $mime, string $extension, ?string $bytes = null, string $disk = 'local'): int
	{
		return $this->insertRow($itemId, 'thumbnail', $path, $mime, $extension, $metadata, false, $bytes, $disk);
	}

	/**
	 * @param array<string, mixed>|null $metadata
	 */
	private function insertRow(int $itemId, string $kind, string $path, string $mime, string $extension, ?array $metadata, bool $primary, ?string $bytes = null, string $disk = 'local'): int
	{
		$this->db->table('item_files')->insert([
			'item_id'       => $itemId,
			'kind'          => $kind,
			'original_name' => 'photo.jpg',
			'stored_name'   => basename($path),
			'is_primary'    => $primary ? 1 : 0,
			'access'        => 'public',
			'disk'          => $disk,
			'path'          => $path,
			'mime_type'     => $mime,
			'extension'     => $extension,
			'file_size'     => $bytes !== null ? strlen($bytes) : 1,
			'checksum'      => $bytes !== null ? hash('sha256', $bytes) : str_repeat('a', 64),
			'metadata'      => $metadata !== null ? json_encode($metadata) : null,
			'created_at'    => '2026-12-10 10:00:00',
		]);

		return (int) $this->db->insertID();
	}

	private function writeObject(string $disk, string $path, string $bytes): void
	{
		$stream = fopen('php://memory', 'w+b');
		fwrite($stream, $bytes);
		rewind($stream);
		$this->storage->disk($disk)->writeStream($path, $stream);
		fclose($stream);
	}

	private function jpeg(int $w, int $h): string
	{
		$image = imagecreatetruecolor($w, $h);
		imagefill($image, 0, 0, imagecolorallocate($image, random_int(0, 255), 90, 60));
		ob_start();
		imagejpeg($image, null, 85);
		imagedestroy($image);

		return (string) ob_get_clean();
	}

	private function webp(int $w, int $h): string
	{
		$image = imagecreatetruecolor($w, $h);
		imagefill($image, 0, 0, imagecolorallocate($image, random_int(0, 255), 90, 60));
		ob_start();
		imagewebp($image, null, 80);
		imagedestroy($image);

		return (string) ob_get_clean();
	}

	// ------------------------------------------------------------------
	// Inspection
	// ------------------------------------------------------------------

	private function rowCount(): int
	{
		return (int) $this->db->table('item_files')->countAllResults();
	}

	/** Thumbnail rows still in the v0.7.4 shape. */
	private function oldRowCount(): int
	{
		return (int) $this->db->table('item_files')
			->where('kind', 'thumbnail')
			->notLike('path', 'thumbnails/', 'after')
			->countAllResults();
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function manifestLines(): array
	{
		if (! is_file($this->manifest)) {
			return [];
		}

		return array_map(
			static fn (string $line): array => json_decode($line, true),
			array_values(array_filter(explode("\n", (string) file_get_contents($this->manifest))))
		);
	}

	/**
	 * @return list<string>
	 */
	private function thumbnailDirectoryFiles(string $variant): array
	{
		$suffix = ['large' => '-l.webp', 'medium' => '-m.webp', 'small' => '-s.webp'][$variant];

		return array_values(array_filter(
			$this->listFiles($this->base . '/public'),
			static fn (string $file): bool => str_ends_with($file, $suffix)
		));
	}

	/**
	 * @return list<string>
	 */
	private function stored(): array
	{
		return array_merge(
			$this->listFiles($this->base . '/protected'),
			$this->listFiles($this->base . '/public'),
			$this->listFiles($this->base . '/legacy')
		);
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
