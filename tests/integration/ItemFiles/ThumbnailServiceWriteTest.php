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
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/**
 * Write paths of ThumbnailService: manual upload, automatic thumbnail from
 * the primary original, reuse and removal.
 *
 * @internal
 */
final class ThumbnailServiceWriteTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private string $base;
	private string $upload;
	private ThumbnailService $service;
	private int $userId;
	private int $itemA;
	private int $itemB;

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

		$this->db->table('users')->insert(['username' => 'tester', 'active' => 1]);
		$this->userId = (int) $this->db->insertID();
		$this->itemA  = $this->createItem();
		$this->itemB  = $this->createItem();

		$this->base = sys_get_temp_dir() . '/emun-thumb-write-' . bin2hex(random_bytes(4));
		mkdir($this->base, 0775, true);

		$this->upload = $this->base . '/upload.jpg';
		$this->makeJpeg($this->upload);

		$config                                = new Storage();
		$config->disks['local']['root']        = $this->base . '/protected';
		$config->disks['local']['public_root'] = $this->base . '/public';

		$this->service = new ThumbnailService(new StorageManager($config));
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->base);

		parent::tearDown();
	}

	// ------------------------------------------------------------------
	// Manual upload
	// ------------------------------------------------------------------

	public function testUploadCreatesOneVariantSetAndKeepsNoMaster(): void
	{
		$id = $this->service->createFromUpload($this->itemA, $this->upload, 'cover.jpg', $this->userId);

		$row      = (new ItemFileModel())->find($id);
		$metadata = ItemFileModel::decodeMetadata($row['metadata']);

		$this->assertSame('thumbnail', $row['kind']);
		$this->assertSame('public', $row['access']);
		$this->assertSame('cover.jpg', $row['original_name']);
		$this->assertSame('manual', $metadata['source']);
		$this->assertSame($this->userId, $metadata['owner_id']);
		$this->assertNull($metadata['source_file_id']);
		$this->assertSame($metadata['variants']['large']['path'], $row['path']);
		$this->assertMatchesRegularExpression('#^thumbnails/\d{4}/\d{2}/#', $row['path']);

		// Public asset: variants live in the public area only, nothing else is written.
		$files = $this->listFiles($this->base . '/public');
		$this->assertCount(count($metadata['variants']), $files);
		$this->assertSame([], $this->listFiles($this->base . '/protected'));
		$this->assertFileExists($this->upload);
	}

	public function testPrivateUploadStaysOutOfThePublicArea(): void
	{
		$this->service->createFromUpload($this->itemA, $this->upload, 'cover.jpg', $this->userId, 'private');

		$this->assertSame([], $this->listFiles($this->base . '/public'));
		$this->assertNotSame([], $this->listFiles($this->base . '/protected'));
	}

	public function testUploadReplacesThePreviousThumbnailAndDeletesItsFiles(): void
	{
		$first  = $this->service->createFromUpload($this->itemA, $this->upload, 'one.jpg', $this->userId);
		$before = $this->stored();

		$second = $this->service->createFromUpload($this->itemA, $this->upload, 'two.jpg', $this->userId);

		$this->assertNotSame($first, $second);
		$this->assertCount(1, $this->service->itemRows($this->itemA));
		$this->assertSame(count($before), count($this->stored()));
		$this->assertNotSame($before, $this->stored());
	}

	public function testUploadKeepsFilesStillUsedByAnotherItem(): void
	{
		$first = $this->service->createFromUpload($this->itemA, $this->upload, 'one.jpg', $this->userId);
		$path  = (new ItemFileModel())->find($first)['path'];
		$this->service->reuse($this->itemB, $first);
		$shared = $this->stored();

		$this->service->createFromUpload($this->itemA, $this->upload, 'two.jpg', $this->userId);

		$this->assertSame(1, $this->service->usageCount($path));
		foreach ($shared as $file) {
			$this->assertFileExists($file);
		}
	}

	public function testUploadOfANonImageWritesNothingAndKeepsThePreviousThumbnail(): void
	{
		$first = $this->service->createFromUpload($this->itemA, $this->upload, 'one.jpg', $this->userId);
		$files = $this->stored();

		$text = $this->base . '/note.txt';
		file_put_contents($text, 'not an image');

		try {
			$this->service->createFromUpload($this->itemA, $text, 'note.txt', $this->userId);
			$this->fail('Expected an exception.');
		} catch (RuntimeException $e) {
			$this->assertStringContainsString('JPEG, PNG, or WebP', $e->getMessage());
		}

		$this->assertSame($files, $this->stored());
		$this->assertSame([(string) $first], array_map(strval(...), array_column($this->service->itemRows($this->itemA), 'id')));
	}

	public function testRegistrationFailureCleansTheWrittenVariants(): void
	{
		try {
			$this->service->createFromUpload($this->itemA, $this->upload, 'cover.jpg', 0);
			$this->fail('Expected an exception.');
		} catch (InvalidArgumentException) {
			// owner_id is required
		}

		$this->assertSame([], $this->listFiles($this->base . '/public'));
		$this->assertSame([], $this->listFiles($this->base . '/protected'));
		$this->assertSame([], $this->service->itemRows($this->itemA));
	}

	// ------------------------------------------------------------------
	// Automatic thumbnail from the primary original
	// ------------------------------------------------------------------

	public function testOriginalCreatesAGeneratedThumbnailInheritingItsAccess(): void
	{
		$original = $this->createOriginal($this->itemA, 'authenticated');
		$before   = hash_file('sha256', $this->base . '/protected/image/2026/12/' . $original . '.jpg');

		$id = $this->service->createFromOriginal($this->itemA, $original, $this->userId);

		$row      = (new ItemFileModel())->find($id);
		$metadata = ItemFileModel::decodeMetadata($row['metadata']);

		$this->assertSame('authenticated', $row['access']);
		$this->assertSame('generated', $metadata['source']);
		$this->assertSame($original, $metadata['source_file_id']);
		$this->assertSame([], $this->listFiles($this->base . '/public'));

		// The original is untouched.
		$this->assertSame('original', (new ItemFileModel())->find($original)['kind']);
		$this->assertSame($before, hash_file('sha256', $this->base . '/protected/image/2026/12/' . $original . '.jpg'));
	}

	public function testOriginalIsIdempotent(): void
	{
		$original = $this->createOriginal($this->itemA);

		$first  = $this->service->createFromOriginal($this->itemA, $original, $this->userId);
		$files  = $this->stored();
		$second = $this->service->createFromOriginal($this->itemA, $original, $this->userId);

		$this->assertSame($first, $second);
		$this->assertSame($files, $this->stored());
		$this->assertCount(1, $this->service->itemRows($this->itemA));
	}

	public function testOriginalSkipsWhatCannotBeAThumbnail(): void
	{
		$secondary = $this->createOriginal($this->itemA, 'public', false);
		$this->assertNull($this->service->createFromOriginal($this->itemA, $secondary, $this->userId));

		$video = $this->createOriginal($this->itemB, 'public', true, 'video/mp4');
		$this->assertNull($this->service->createFromOriginal($this->itemB, $video, $this->userId));

		$this->assertSame([], $this->service->itemRows($this->itemA));
		$this->assertSame([], $this->service->itemRows($this->itemB));
	}

	public function testOriginalNeverReplacesAManualThumbnail(): void
	{
		$manual   = $this->service->createFromUpload($this->itemA, $this->upload, 'cover.jpg', $this->userId);
		$original = $this->createOriginal($this->itemA);
		$files    = $this->stored();

		$this->assertNull($this->service->createFromOriginal($this->itemA, $original, $this->userId));
		$this->assertSame($files, $this->stored());
		$this->assertSame($manual, (int) $this->service->itemRows($this->itemA)[0]['id']);
	}

	public function testANewPrimaryOriginalReplacesTheGeneratedThumbnail(): void
	{
		$first = $this->createOriginal($this->itemA);
		$one   = $this->service->createFromOriginal($this->itemA, $first, $this->userId);

		$this->db->table('item_files')->where('id', $first)->update(['is_primary' => 0]);
		$second = $this->createOriginal($this->itemA);
		$two    = $this->service->createFromOriginal($this->itemA, $second, $this->userId);

		$this->assertNotSame($one, $two);
		$this->assertCount(1, $this->service->itemRows($this->itemA));
		$this->assertSame($second, ItemFileModel::decodeMetadata($this->service->itemRows($this->itemA)[0]['metadata'])['source_file_id']);
	}

	public function testOriginalOfAnotherItemIsRejected(): void
	{
		$original = $this->createOriginal($this->itemA);

		$this->assertNull($this->service->createFromOriginal($this->itemB, $original, $this->userId));
	}

	// ------------------------------------------------------------------
	// Reuse and removal
	// ------------------------------------------------------------------

	public function testReplaceWithAssetCopiesNothingAndReleasesThePreviousOne(): void
	{
		$mine    = $this->service->createFromUpload($this->itemA, $this->upload, 'mine.jpg', $this->userId);
		$theirs  = $this->service->createFromUpload($this->itemB, $this->upload, 'theirs.jpg', $this->userId);
		$minePath = (new ItemFileModel())->find($mine)['path'];
		$theirsPath = (new ItemFileModel())->find($theirs)['path'];
		$files = $this->stored();

		$this->service->replaceWithAsset($this->itemA, $theirs);

		$this->assertSame(2, $this->service->usageCount($theirsPath));
		$this->assertSame(0, $this->service->usageCount($minePath));
		$this->assertCount(intdiv(count($files), 2), $this->stored());
		$this->assertCount(1, $this->service->itemRows($this->itemA));
	}

	public function testRemoveFromItemKeepsSharedFilesAndTheOriginal(): void
	{
		$original = $this->createOriginal($this->itemA);
		$id       = $this->service->createFromOriginal($this->itemA, $original, $this->userId);
		$path     = (new ItemFileModel())->find($id)['path'];
		$this->service->reuse($this->itemB, $id);
		$files = $this->stored();

		$this->service->removeFromItem($this->itemA);

		$this->assertSame([], $this->service->itemRows($this->itemA));
		$this->assertSame(1, $this->service->usageCount($path));
		$this->assertSame($files, $this->stored());

		$this->service->removeFromItem($this->itemB);

		$this->assertSame(0, $this->service->usageCount($path));
		$this->assertCount(1, $this->stored());
		$this->assertNotNull((new ItemFileModel())->find($original));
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
	 * An original row backed by a real file under image/2026/12/<id>.jpg.
	 */
	private function createOriginal(int $itemId, string $access = 'public', bool $primary = true, string $mime = 'image/jpeg'): int
	{
		$this->db->table('item_files')->insert([
			'item_id'       => $itemId,
			'kind'          => 'original',
			'original_name' => 'photo.jpg',
			'stored_name'   => 'pending.jpg',
			'is_primary'    => $primary ? 1 : 0,
			'access'        => $access,
			'disk'          => 'local',
			'path'          => 'image/2026/12/pending.jpg',
			'mime_type'     => $mime,
			'extension'     => 'jpg',
			'file_size'     => 1,
			'checksum'      => str_repeat('a', 64),
			'created_at'    => date('Y-m-d H:i:s'),
		]);
		$id = (int) $this->db->insertID();

		$path = 'image/2026/12/' . $id . '.jpg';
		$this->db->table('item_files')->where('id', $id)->update(['path' => $path, 'stored_name' => $id . '.jpg']);

		$target = $this->base . '/protected/' . $path;
		if (! is_dir(dirname($target))) {
			mkdir(dirname($target), 0775, true);
		}
		$this->makeJpeg($target);

		return $id;
	}

	private function makeJpeg(string $path): void
	{
		$image = imagecreatetruecolor(2000, 1000);
		imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));
		imagejpeg($image, $path, 90);
		imagedestroy($image);
	}

	/**
	 * Every object in storage, public and protected areas.
	 *
	 * @return list<string>
	 */
	private function stored(): array
	{
		return array_merge(
			$this->listFiles($this->base . '/protected'),
			$this->listFiles($this->base . '/public')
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
