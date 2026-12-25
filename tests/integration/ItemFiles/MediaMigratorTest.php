<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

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
final class MediaMigratorTest extends CIUnitTestCase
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

	public function testDryRunWritesNothing(): void
	{
		$result = $this->migrator->run('local', 'other', false);

		$this->assertGreaterThan(0, $result['would_copy']);
		$this->assertSame(0, $result['copied']);
		$this->assertFalse($this->storage->disk('other')->exists($this->originalPath));
		$this->assertSame(0, $this->db->table('item_files')->where('disk', 'other')->countAllResults());
	}

	public function testExecuteCopiesAndVerifiesWithoutTouchingTheDatabase(): void
	{
		$result = $this->migrator->run('local', 'other', true);

		$this->assertSame([], $result['failed']);
		$this->assertSame([], $result['missing']);
		$this->assertSame($result['objects'], $result['copied']);
		$this->assertSame(
			$this->originalBody,
			stream_get_contents($this->storage->disk('other')->readStream($this->originalPath))
		);

		// The source is kept and the rows still point at it.
		$this->assertTrue($this->storage->disk('local')->exists($this->originalPath));
		$this->assertSame(0, $this->db->table('item_files')->where('disk', 'other')->countAllResults());
	}

	public function testThumbnailsKeepTheirVisibilityArea(): void
	{
		$this->migrator->run('local', 'other', true);

		$files = new ItemFileModel();
		$pub   = ThumbnailService::objectPaths(ItemFileModel::decodeMetadata($files->find($this->publicThumbId)['metadata']));
		$priv  = ThumbnailService::objectPaths(ItemFileModel::decodeMetadata($files->find($this->privateThumbId)['metadata']));

		$this->assertNotEmpty($pub);
		$this->assertNotEmpty($priv);

		foreach ($pub as $path) {
			$this->assertFileExists($this->base . '/b-public/' . $path);
			$this->assertFileDoesNotExist($this->base . '/b-protected/' . $path);
		}

		foreach ($priv as $path) {
			$this->assertFileExists($this->base . '/b-protected/' . $path);
			$this->assertFileDoesNotExist($this->base . '/b-public/' . $path);
		}
	}

	public function testSwitchMovesTheRowsAndASecondRunIsANoOp(): void
	{
		$first = $this->migrator->run('local', 'other', true, true);

		$this->assertSame(3, $first['rows_switched']);
		$this->assertSame(0, $this->db->table('item_files')->where('disk', 'local')->countAllResults());

		// Nothing is left on the source disk to migrate; the target is untouched.
		$again = $this->migrator->run('local', 'other', true, true);

		$this->assertSame(0, $again['objects']);
		$this->assertSame(0, $again['rows_switched']);
	}

	public function testRepeatingTheCopyKeepsWhatIsAlreadyThere(): void
	{
		$this->migrator->run('local', 'other', true);
		$again = $this->migrator->run('local', 'other', true);

		$this->assertSame(0, $again['copied']);
		$this->assertSame($again['objects'], $again['present']);
	}

	public function testChecksumMismatchBlocksTheCopyAndTheSwitch(): void
	{
		$this->db->table('item_files')->where('id', $this->originalId)->update(['checksum' => str_repeat('a', 64)]);

		$result = $this->migrator->run('local', 'other', true, true);

		$this->assertCount(1, $result['failed']);
		$this->assertFalse($this->storage->disk('other')->exists($this->originalPath));
		$this->assertSame('local', (new ItemFileModel())->find($this->originalId)['disk']);

		// The healthy rows still move.
		$this->assertSame('other', (new ItemFileModel())->find($this->publicThumbId)['disk']);
	}

	public function testMissingSourceObjectKeepsItsRowOnTheSourceDisk(): void
	{
		$this->storage->disk('local')->delete($this->originalPath);

		$result = $this->migrator->run('local', 'other', true, true);

		$this->assertSame([$this->originalPath], $result['missing']);
		$this->assertSame('local', (new ItemFileModel())->find($this->originalId)['disk']);
	}

	public function testManifestListsEveryVerifiedObject(): void
	{
		$manifest = $this->base . '/out/manifest.jsonl';

		$result = $this->migrator->run('local', 'other', true, false, $manifest);
		$lines  = array_filter(explode("\n", (string) file_get_contents($manifest)));

		$this->assertCount($result['objects'], $lines);

		$line = json_decode($lines[array_key_first($lines)], true);
		$this->assertSame('local', $line['from']);
		$this->assertSame('other', $line['to']);
		$this->assertArrayHasKey('sha256', $line);
	}

	public function testTheTwoDisksMustDiffer(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->migrator->run('local', 'local', false);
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
