<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Items;

use App\Libraries\Items\ItemThumbnailManager;
use App\Libraries\Thumbnails\ThumbnailService;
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
final class ItemThumbnailManagerTest extends CIUnitTestCase
{
	use ActsAsUser;

	private const ITEM_ID = 5;

	/** @var ThumbnailService&MockObject */
	private $thumbnails;

	/** @var ItemFileModel&MockObject */
	private $fileModel;

	/** @var ItemModel&MockObject */
	private $itemModel;

	private ItemThumbnailManager $manager;

	protected function setUp(): void
	{
		parent::setUp();

		helper('auth');

		$this->thumbnails = $this->createMock(ThumbnailService::class);
		$this->fileModel  = $this->createMock(ItemFileModel::class);
		$this->itemModel  = $this->createMock(ItemModel::class);

		$this->manager = new ItemThumbnailManager(
			$this->thumbnails,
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
		$file->method('getTempName')->willReturn('/tmp/php-upload');
		$file->method('getClientName')->willReturn('cover.jpg');
		$file->method('getError')->willReturn(UPLOAD_ERR_OK);

		return $file;
	}

	/**
	 * Gallery asset 7: a thumbnail row owned by user 10.
	 */
	private function givenAsset(string $access = 'public', int $owner = 10): void
	{
		$this->fileModel->method('find')->willReturn([
			'id'       => 7,
			'item_id'  => 3,
			'kind'     => 'thumbnail',
			'access'   => $access,
			'metadata' => json_encode(['owner_id' => $owner]),
		]);
	}

	/*
	|--------------------------------------------------------------------------
	| No thumbnail action
	|--------------------------------------------------------------------------
	*/

	public function testNoActionChangesNothing(): void
	{
		$this->thumbnails->expects($this->never())->method('createFromUpload');
		$this->thumbnails->expects($this->never())->method('replaceWithAsset');
		$this->thumbnails->expects($this->never())->method('removeFromItem');

		$this->assertSame(
			['level' => 'success', 'message' => 'Item updated.', 'redirect' => 'index'],
			$this->manager->apply(self::ITEM_ID, null, 0, false)
		);
	}

	/*
	|--------------------------------------------------------------------------
	| Upload
	|--------------------------------------------------------------------------
	*/

	public function testUploadCreatesTheThumbnail(): void
	{
		$this->thumbnails->expects($this->once())
			->method('createFromUpload')
			->with(self::ITEM_ID, '/tmp/php-upload', 'cover.jpg', $this->anything())
			->willReturn(11);

		$result = $this->manager->apply(self::ITEM_ID, $this->upload(), 0, false);

		$this->assertSame('success', $result['level']);
		$this->assertSame('index', $result['redirect']);
	}

	public function testUploadTakesPrecedenceOverGalleryAndRemoval(): void
	{
		$this->thumbnails->expects($this->once())->method('createFromUpload')->willReturn(11);
		$this->thumbnails->expects($this->never())->method('replaceWithAsset');
		$this->thumbnails->expects($this->never())->method('removeFromItem');

		$this->manager->apply(self::ITEM_ID, $this->upload(), 7, true);
	}

	public function testUploadFailureWarnsAndGoesBack(): void
	{
		$this->thumbnails->method('createFromUpload')
			->willThrowException(new \RuntimeException('disk full'));

		$result = $this->manager->apply(self::ITEM_ID, $this->upload(), 0, false);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('back', $result['redirect']);
		$this->assertSame('Item updated, but thumbnail replacement failed.', $result['message']);
	}

	/*
	|--------------------------------------------------------------------------
	| Media Gallery
	|--------------------------------------------------------------------------
	*/

	public function testGalleryAssetNotFoundWarnsAndGoesBack(): void
	{
		$this->actAs(['media.use']);

		$this->fileModel->method('find')->willReturn(null);
		$this->thumbnails->expects($this->never())->method('replaceWithAsset');

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('back', $result['redirect']);
		$this->assertStringContainsString('not available', $result['message']);
	}

	public function testOnlyThumbnailRowsCanBeUsedFromTheGallery(): void
	{
		$this->actAs(['media.use']);

		$this->fileModel->method('find')->willReturn(['id' => 7, 'item_id' => 3, 'kind' => 'original', 'access' => 'public']);
		$this->thumbnails->expects($this->never())->method('replaceWithAsset');

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertStringContainsString('not available', $result['message']);
	}

	public function testUserWithoutMediaUseCannotUseAnAsset(): void
	{
		$this->actAs(['files.manage.all']);
		$this->givenAsset('public');

		$this->thumbnails->expects($this->never())->method('replaceWithAsset');

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertStringContainsString('not available', $result['message']);
	}

	public function testPrivateAssetOfAnotherOwnerIsRejected(): void
	{
		$this->actAs(['media.use'], 99);
		$this->givenAsset('private', 10);

		$this->thumbnails->expects($this->never())->method('replaceWithAsset');

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertStringContainsString('not available', $result['message']);
	}

	/**
	 * @dataProvider provideAllowedAssets
	 *
	 * @param list<string> $permissions
	 */
	public function testAllowedAssetsCanBeUsed(string $access, array $permissions, int $userId): void
	{
		$this->actAs($permissions, $userId);
		$this->givenAsset($access, 10);

		$this->thumbnails->expects($this->once())
			->method('replaceWithAsset')->with(self::ITEM_ID, 7)->willReturn(12);

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertSame('success', $result['level']);
	}

	/** @return array<string, array{string, list<string>, int}> */
	public static function provideAllowedAssets(): array
	{
		return [
			'public'                       => ['public', ['media.use'], 99],
			'authenticated by any user'    => ['authenticated', ['media.use'], 99],
			'private by its owner'         => ['private', ['media.use'], 10],
			'private by a media manager'   => ['private', ['media.use', 'media.manage.all'], 99],
		];
	}

	public function testGalleryFailureWarnsAndGoesBack(): void
	{
		$this->actAs(['media.use']);
		$this->givenAsset('public');

		$this->thumbnails->method('replaceWithAsset')
			->willThrowException(new \RuntimeException('boom'));

		$result = $this->manager->apply(self::ITEM_ID, null, 7, false);

		$this->assertSame('back', $result['redirect']);
		$this->assertStringContainsString('could not be used', $result['message']);
	}

	public function testDashboardThumbnailHidesAForeignPrivateAsset(): void
	{
		$this->actAs(['items.edit.own'], 99);

		$this->thumbnails->method('itemRows')->willReturn([[
			'id' => 7, 'item_id' => self::ITEM_ID, 'kind' => 'thumbnail', 'access' => 'private',
			'original_name' => 'a.jpg', 'path' => 'thumbnails/2026/12/a-l.webp',
			'metadata' => json_encode(['owner_id' => 10, 'source' => 'manual']),
		]]);

		$this->assertNull($this->manager->dashboardThumbnail(self::ITEM_ID));
	}

	public function testDashboardThumbnailShowsAnAllowedAsset(): void
	{
		$this->actAs(['items.edit.own'], 10);

		$this->thumbnails->method('itemRows')->willReturn([[
			'id' => 7, 'item_id' => self::ITEM_ID, 'kind' => 'thumbnail', 'access' => 'private',
			'original_name' => 'a.jpg', 'path' => 'thumbnails/2026/12/a-l.webp',
			'metadata' => json_encode(['owner_id' => 10, 'source' => 'manual', 'variants' => [
				'medium' => ['path' => 'thumbnails/2026/12/a-m.webp', 'width' => 360, 'height' => 240, 'size' => 1],
			]]),
		]]);
		$this->thumbnails->method('usageCount')->willReturn(3);

		$result = $this->manager->dashboardThumbnail(self::ITEM_ID);

		$this->assertSame('a.jpg', $result['name']);
		$this->assertSame(3, $result['usage_count']);
		$this->assertStringContainsString('media/7/medium', $result['url']);
	}

	/*
	|--------------------------------------------------------------------------
	| Removal
	|--------------------------------------------------------------------------
	*/

	public function testRemoveThumbnailSucceeds(): void
	{
		$this->thumbnails->expects($this->once())
			->method('removeFromItem')->with(self::ITEM_ID);

		$this->assertSame(
			'success',
			$this->manager->apply(self::ITEM_ID, null, 0, true)['level']
		);
	}

	public function testRemoveFailureWarnsAndGoesToIndex(): void
	{
		$this->thumbnails->method('removeFromItem')
			->willThrowException(new \RuntimeException('boom'));

		$result = $this->manager->apply(self::ITEM_ID, null, 0, true);

		$this->assertSame('warning', $result['level']);
		$this->assertSame('index', $result['redirect']);
		$this->assertStringContainsString('could not be removed', $result['message']);
	}
}
