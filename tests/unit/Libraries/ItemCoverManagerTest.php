<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries;

use App\Libraries\ItemCoverManager;
use App\Libraries\ItemFileUploader;
use App\Libraries\ThumbnailVisibilitySynchronizer;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Support\ActsAsUser;

/**
 * @internal
 */
final class ItemCoverManagerTest extends CIUnitTestCase
{
	use ActsAsUser;

	private const ITEM_ID = 5;

	/** @var ItemFileUploader&MockObject */
	private $uploader;

	/** @var ThumbnailVisibilitySynchronizer&MockObject */
	private $synchronizer;

	/** @var ItemFileModel&MockObject */
	private $fileModel;

	/** @var ItemModel&MockObject */
	private $itemModel;

	private ItemCoverManager $manager;

	protected function setUp(): void
	{
		parent::setUp();

		helper('auth');

		$this->uploader     = $this->createMock(ItemFileUploader::class);
		$this->synchronizer = $this->createMock(ThumbnailVisibilitySynchronizer::class);
		$this->fileModel    = $this->createMock(ItemFileModel::class);
		$this->itemModel    = $this->createMock(ItemModel::class);

		$this->manager = new ItemCoverManager(
			$this->uploader,
			$this->synchronizer,
			$this->fileModel,
			$this->itemModel
		);
	}

	protected function tearDown(): void
	{
		Services::reset(true);

		parent::tearDown();
	}

	private function upload(): UploadedFile
	{
		$file = $this->createMock(UploadedFile::class);
		$file->method('isValid')->willReturn(true);
		$file->method('getError')->willReturn(UPLOAD_ERR_OK);

		return $file;
	}

	/**
	 * Library source file 7 belonging to item 3 (owner 10).
	 */
	private function givenLibrarySource(): void
	{
		$this->fileModel->method('find')->willReturn(['id' => 7, 'item_id' => 3]);

		$this->itemModel->method('find')->willReturn([
			'id'        => 3,
			'owner_id'  => 10,
			'is_locked' => 1,
		]);
	}

	/*
	|--------------------------------------------------------------------------
	| No cover action
	|--------------------------------------------------------------------------
	*/

	public function testNoActionJustSynchronizes(): void
	{
		$this->uploader->expects($this->never())->method('upload');

		$this->synchronizer->expects($this->once())
			->method('sync')->with(self::ITEM_ID)->willReturn(true);

		$this->assertSame(
			['level' => 'success', 'message' => 'Item updated.', 'redirect' => 'index'],
			$this->manager->apply(self::ITEM_ID, null, 0, false)
		);
	}

	public function testFinalSyncFailureWarnsAndGoesToIndex(): void
	{
		$this->synchronizer->method('sync')->willReturn(false);

		$result = $this->manager->apply(self::ITEM_ID, null, 0, false);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('index', $result['redirect']);
		$this->assertStringContainsString('synchronization failed', $result['message']);
	}

	/*
	|--------------------------------------------------------------------------
	| Upload
	|--------------------------------------------------------------------------
	*/

	public function testUploadReplacesThumbnail(): void
	{
		$file = $this->upload();

		$this->uploader->expects($this->once())
			->method('upload')->with(self::ITEM_ID, $file, 'thumbnail');

		$this->synchronizer->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, $file, 0, false);

		$this->assertSame('success', $result['level']);
		$this->assertSame('index', $result['redirect']);
	}

	public function testUploadTakesPrecedenceOverLibraryAndRemoval(): void
	{
		$this->uploader->expects($this->once())->method('upload');
		$this->uploader->expects($this->never())->method('attachManualThumbnail');
		$this->uploader->expects($this->never())->method('removeManualCover');

		$this->synchronizer->method('sync')->willReturn(true);

		$this->manager->apply(self::ITEM_ID, $this->upload(), 7, true);
	}

	public function testUploadFailureWarnsAndGoesBack(): void
	{
		$this->uploader->method('upload')
			->willThrowException(new \RuntimeException('disk full'));

		$this->synchronizer->expects($this->once())
			->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, $this->upload(), 0, false);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('back', $result['redirect']);
		$this->assertSame(
			'Item updated, but thumbnail replacement failed.',
			$result['message']
		);
	}

	public function testUploadFailureMentionsSyncFailureToo(): void
	{
		$this->uploader->method('upload')
			->willThrowException(new \RuntimeException('disk full'));

		$this->synchronizer->method('sync')->willReturn(false);

		$result = $this->manager->apply(self::ITEM_ID, $this->upload(), 0, false);

		$this->assertStringContainsString('also failed', $result['message']);
	}

	/*
	|--------------------------------------------------------------------------
	| Media library
	|--------------------------------------------------------------------------
	*/

	public function testLibraryFileNotFoundWarnsAndGoesBack(): void
	{
		$this->actAs(['files.manage.all']);

		$this->fileModel->method('find')->willReturn(null);

		$this->uploader->expects($this->never())->method('attachManualThumbnail');
		$this->synchronizer->expects($this->once())->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('back', $result['redirect']);
		$this->assertStringContainsString('not available', $result['message']);
	}

	public function testLibrarySourceOfAnotherOwnerIsRejected(): void
	{
		$this->actAs(['files.manage.own'], 99);
		$this->givenLibrarySource();

		$this->uploader->expects($this->never())->method('attachManualThumbnail');
		$this->synchronizer->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertStringContainsString('not available', $result['message']);
	}

	public function testLibrarySourceOfTrashedItemIsRejected(): void
	{
		$this->actAs(['files.manage.all']);

		$this->fileModel->method('find')->willReturn(['id' => 7, 'item_id' => 3]);
		$this->itemModel->method('find')->willReturn(null);

		$this->uploader->expects($this->never())->method('attachManualThumbnail');
		$this->synchronizer->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertStringContainsString('not available', $result['message']);
	}

	public function testLibraryAttachWorksForOwnerEvenWhenSourceIsLocked(): void
	{
		$this->actAs(['files.manage.own'], 10);
		$this->givenLibrarySource();

		$this->uploader->expects($this->once())
			->method('attachManualThumbnail')->with(self::ITEM_ID, 7);

		$this->synchronizer->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertSame('success', $result['level']);
	}

	public function testLibraryAttachFailureWarnsAndGoesBack(): void
	{
		$this->actAs(['files.manage.all']);
		$this->givenLibrarySource();

		$this->uploader->method('attachManualThumbnail')
			->willThrowException(new \RuntimeException('boom'));

		$this->synchronizer->expects($this->once())->method('sync')->willReturn(true);

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertSame('back', $result['redirect']);
		$this->assertStringContainsString('could not be attached', $result['message']);
	}

	/*
	|--------------------------------------------------------------------------
	| Removal
	|--------------------------------------------------------------------------
	*/

	public function testRemoveCoverSucceeds(): void
	{
		$this->uploader->expects($this->once())
			->method('removeManualCover')->with(self::ITEM_ID)->willReturn(true);

		$this->synchronizer->method('sync')->willReturn(true);

		$this->assertSame(
			'success',
			$this->manager->apply(self::ITEM_ID, null, 0, true)['level']
		);
	}

	public function testRemoveCoverSyncFailureWarnsAndGoesToIndex(): void
	{
		$this->uploader->method('removeManualCover')->willReturn(false);

		$this->synchronizer->expects($this->never())->method('sync');

		$result = $this->manager->apply(self::ITEM_ID, null, 0, true);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('index', $result['redirect']);
		$this->assertStringContainsString('manual cover removed', $result['message']);
	}
}