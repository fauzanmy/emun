<?php

declare(strict_types=1);

namespace Tests\Integration\ItemFiles;

use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use App\Libraries\Thumbnails\ThumbnailService;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use RuntimeException;

/**
 * What ItemFileUploader leaves behind when something fails.
 *
 * @internal
 */
final class ItemFileUploaderCleanupTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $itemId;
	private string $source;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert(['username' => 'cleanup-' . bin2hex(random_bytes(3)), 'active' => 1]);
		$userId = (int) $this->db->insertID();
		$ulid   = strtoupper(bin2hex(random_bytes(13)));

		$this->db->table('items')->insert([
			'ulid'       => $ulid,
			'created_by' => $userId,
			'owner_id'   => $userId,
			'title'      => 'Item',
			'slug'       => 'item-' . strtolower($ulid),
			'item_type'  => 'document',
			'status'     => 'draft',
		]);

		$this->itemId = (int) $this->db->insertID();

		$this->source = (string) tempnam(sys_get_temp_dir(), 'emun-cleanup-');
		file_put_contents($this->source, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");
	}

	protected function tearDown(): void
	{
		@unlink($this->source);

		parent::tearDown();
	}

	private function upload(): UploadedFile
	{
		return new class ($this->source, 'report.pdf', null, (int) filesize($this->source), UPLOAD_ERR_OK) extends UploadedFile {
			public function isValid(): bool
			{
				return true;
			}
		};
	}

	private function uploaderWith(StorageInterface $disk): ItemFileUploader
	{
		$storage = $this->createMock(StorageManager::class);
		$storage->method('defaultDiskName')->willReturn('local');
		$storage->method('disk')->willReturn($disk);

		return new ItemFileUploader($storage, $this->createMock(ThumbnailService::class));
	}

	private function countFiles(): int
	{
		return $this->db->table('item_files')->countAllResults();
	}

	public function testAFailureAfterStoringDeletesTheObjectAndLeavesNoRecord(): void
	{
		$written = null;

		$disk = $this->createMock(StorageInterface::class);
		$disk->method('writeStream')->willReturnCallback(static function (string $path) use (&$written): void {
			$written = $path;
		});
		$disk->method('fileSize')->willThrowException(new RuntimeException('size unavailable'));
		$disk->expects($this->once())
			->method('delete')
			->willReturnCallback(function (string $path) use (&$written): void {
				$this->assertSame($written, $path);
			});

		try {
			$this->uploaderWith($disk)->upload($this->itemId, $this->upload(), 'original', true);
			$this->fail('Expected the storage failure to be rethrown.');
		} catch (RuntimeException $e) {
			$this->assertSame('size unavailable', $e->getMessage());
		}

		$this->assertMatchesRegularExpression('#^pdf/\d{4}/\d{2}/[0-9a-f]{32}\.pdf$#', (string) $written);
		$this->assertSame(0, $this->countFiles());
	}

	public function testAFailedWriteDeletesNothing(): void
	{
		$disk = $this->createMock(StorageInterface::class);
		$disk->method('writeStream')->willThrowException(new RuntimeException('disk full'));
		$disk->expects($this->never())->method('delete');

		$this->expectExceptionMessage('disk full');

		try {
			$this->uploaderWith($disk)->upload($this->itemId, $this->upload(), 'attachment');
		} finally {
			$this->assertSame(0, $this->countFiles());
		}
	}

	public function testDeletingARecordWithoutAPathIsRefusedAndKeepsTheRecord(): void
	{
		$this->db->table('item_files')->insert([
			'item_id'       => $this->itemId,
			'kind'          => 'attachment',
			'original_name' => 'a.pdf',
			'stored_name'   => 'a.pdf',
			'is_primary'    => false,
			'access'        => 'public',
			'disk'          => 'local',
			'path'          => '',
			'mime_type'     => 'application/pdf',
			'extension'     => 'pdf',
			'file_size'     => 7,
			'checksum'      => str_repeat('a', 64),
			'created_at'    => date('Y-m-d H:i:s'),
		]);
		$fileId = (int) $this->db->insertID();

		$disk = $this->createMock(StorageInterface::class);
		$disk->expects($this->never())->method('delete');

		try {
			$this->uploaderWith($disk)->deleteFile($fileId);
			$this->fail('Expected the invalid record to be refused.');
		} catch (RuntimeException $e) {
			$this->assertSame('Invalid file metadata for deletion.', $e->getMessage());
		}

		$this->assertSame(1, $this->countFiles());
	}
}
