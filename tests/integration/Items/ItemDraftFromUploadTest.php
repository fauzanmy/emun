<?php

declare(strict_types=1);

namespace Tests\Integration\Items;

use App\Libraries\Files\ItemFileUploader;
use App\Libraries\Items\ItemDraftFromUpload;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use RuntimeException;

/**
 * Failure handling of the batch draft creation. The success path is
 * covered end to end by FileUploadActionsTest.
 *
 * @internal
 */
final class ItemDraftFromUploadTest extends CIUnitTestCase
{
	use DatabaseTestTrait;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $userId;

	protected function setUp(): void
	{
		parent::setUp();

		foreach (['item_files', 'item_counters', 'items', 'collections', 'users'] as $table) {
			$this->db->table($table)->emptyTable();
		}

		$this->db->table('users')->insert([
			'username' => 'drafter-' . bin2hex(random_bytes(3)),
			'active'   => 1,
		]);

		$this->userId = (int) $this->db->insertID();
	}

	private function upload(string $name = 'report.pdf'): UploadedFile
	{
		return new UploadedFile('/nonexistent/' . $name, $name, null, 10, UPLOAD_ERR_OK);
	}

	private function countItems(): int
	{
		// Purged rows are gone; soft-deleted rows would still count here.
		return $this->db->table('items')->countAllResults();
	}

	public function testARefusedFileTypeCreatesNoItem(): void
	{
		$uploader = $this->createMock(ItemFileUploader::class);
		$uploader->method('getMimeType')->willThrowException(new RuntimeException('This file type is not allowed.'));
		$uploader->expects($this->never())->method('upload');

		$drafts = new ItemDraftFromUpload(null, $uploader);

		$this->expectException(RuntimeException::class);

		try {
			$drafts->create($this->upload(), $this->userId);
		} finally {
			$this->assertSame(0, $this->countItems());
		}
	}

	public function testAFailedStoragePurgesTheNewItem(): void
	{
		$uploader = $this->createMock(ItemFileUploader::class);
		$uploader->method('getMimeType')->willReturn('application/pdf');
		$uploader->method('upload')->willThrowException(new RuntimeException('disk full'));

		$drafts = new ItemDraftFromUpload(null, $uploader);

		try {
			$drafts->create($this->upload(), $this->userId);
			$this->fail('Expected the storage failure to be rethrown.');
		} catch (RuntimeException $e) {
			$this->assertSame('disk full', $e->getMessage());
		}

		$this->assertSame(0, $this->countItems());
	}

	public function testCreateAllKeepsGoingAfterAFailure(): void
	{
		$uploader = $this->createMock(ItemFileUploader::class);
		$uploader->method('getMimeType')->willReturnCallback(
			static fn (UploadedFile $file): string => $file->getClientName() === 'bad.exe'
				? throw new RuntimeException('This file type is not allowed.')
				: 'application/pdf'
		);

		$results = (new ItemDraftFromUpload(null, $uploader))->createAll([
			$this->upload('bad.exe'),
			'not a file',
			$this->upload('good_one.pdf'),
		], $this->userId);

		$this->assertSame([false, false, true], array_column($results, 'success'));
		$this->assertSame(['bad.exe', 'Unknown file', 'good_one.pdf'], array_column($results, 'name'));
		$this->assertSame('File could not be processed.', $results[0]['message']);
		$this->assertSame('Invalid upload data.', $results[1]['message']);

		$item = $results[2]['item'];
		$this->assertSame('good one', $item['title']);
		$this->assertSame('document', $item['item_type']);
		$this->assertSame('draft', $item['status']);
		$this->assertSame($this->userId, (int) $item['owner_id']);
		$this->assertSame($this->userId, (int) $item['created_by']);
		$this->assertSame(1, $this->countItems());
	}
}
