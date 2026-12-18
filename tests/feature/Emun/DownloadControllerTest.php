<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use League\Flysystem\UnableToCheckExistence;
use Tests\Support\FileFeatureFixtures;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for the public download endpoint
 * (Emun\DownloadController, route emun.download).
 *
 * They pin the visibility gates, the per-file access policy, the download
 * counter and the cache headers before the sending code is shared with
 * the dashboard.
 *
 * @internal
 */
final class DownloadControllerTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;
	use FileFeatureFixtures;

	private const DENIED_BODY = 'You do not have permission to download this file.';
	private const SIGNED_URL  = 'https://bucket.example.test/signed-download';

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $ownerId;

	private int $collectionId;

	/** @var array<string, mixed>|null Options passed to temporaryUrl() */
	private ?array $remoteOptions = null;

	protected function setUp(): void
	{
		parent::setUp();

		// Guest requests must not inherit a login left by an earlier test.
		if (auth()->loggedIn()) {
			auth()->logout();
		}

		// redirect() reuses one shared response; its headers must not
		// leak in from an earlier test.
		Services::resetSingle('redirectresponse');

		$this->setUpItemFixtures();
		$this->setUpFileFixtures();

		$owner              = $this->createUser('author');
		$this->ownerId      = (int) $owner->id;
		$this->collectionId = $this->createCollection($this->ownerId);
	}

	protected function tearDown(): void
	{
		$this->tearDownFileFixtures();
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	/**
	 * A published item in the public collection, with one file.
	 *
	 * @param array<string, mixed> $file
	 * @param array<string, mixed> $item
	 */
	private function publicFile(array $file = [], array $item = [], ?string $contents = "%PDF-1.4\n%%EOF\n"): int
	{
		$itemId = $this->createItem($this->ownerId, array_merge([
			'collection_id' => $this->collectionId,
			'status'        => 'published',
		], $item));

		return $this->createFile($itemId, $file, $contents);
	}

	private function downloadCount(int $fileId): int
	{
		$itemId = (int) $this->fetchFile($fileId)['item_id'];

		return (int) $this->db->table('item_counters')
			->where('item_id', $itemId)
			->get()
			->getRowArray()['download_count'];
	}

	private function guestGet(int $fileId): TestResponse
	{
		return $this->get("download/{$fileId}");
	}

	private function assertNotFound(callable $request): void
	{
		try {
			$response = $request();
		} catch (PageNotFoundException) {
			$this->addToAssertionCount(1);

			return;
		}

		$this->assertSame(404, $response->response()->getStatusCode());
	}

	/**
	 * Replace the storage service with a remote (S3-like) disk.
	 */
	private function useRemoteDisk(?string $url = self::SIGNED_URL, bool $failing = false): void
	{
		$disk = $this->createMock(StorageInterface::class);

		if ($failing) {
			$disk->method('exists')->willThrowException(UnableToCheckExistence::forLocation('x'));
		} else {
			$disk->method('exists')->willReturn(true);
		}

		$disk->method('localPath')->willReturn(null);
		$disk->method('temporaryUrl')->willReturnCallback(function (string $path, $expires, array $options) use ($url) {
			$this->remoteOptions = $options;

			return $url;
		});

		$storage = $this->createMock(StorageManager::class);
		$storage->method('disk')->willReturn($disk);

		Services::injectMock('storage', $storage);
	}

	/*
	|--------------------------------------------------------------------------
	| Public files on a local disk
	|--------------------------------------------------------------------------
	*/

	public function testGuestDownloadsAPublicFileAndTheCounterGoesUp(): void
	{
		$fileId = $this->publicFile(['original_name' => 'C:\\docs\\annual report.pdf']);

		$sent = $this->sentFile($this->guestGet($fileId));

		$this->assertStringStartsWith('attachment', $sent->getHeaderLine('Content-Disposition'));
		$this->assertStringContainsString('annual report.pdf', $sent->getHeaderLine('Content-Disposition'));
		$this->assertStringNotContainsString('docs', $sent->getHeaderLine('Content-Disposition'));
		$this->assertSame('nosniff', $sent->getHeaderLine('X-Content-Type-Options'));
		// The framework default for downloads, left as it is.
		$this->assertSame('private, no-transform, no-store, must-revalidate', $sent->getHeaderLine('Cache-Control'));
		$this->assertSame(1, $this->downloadCount($fileId));
	}

	public function testEveryDownloadCounts(): void
	{
		$fileId = $this->publicFile();

		$this->guestGet($fileId);
		$this->guestGet($fileId);

		$this->assertSame(2, $this->downloadCount($fileId));
	}

	public function testAnEmptyFileNameFallsBackToDownload(): void
	{
		$fileId = $this->publicFile(['original_name' => '']);

		$sent = $this->sentFile($this->guestGet($fileId));

		$this->assertStringContainsString('filename="download"', $sent->getHeaderLine('Content-Disposition'));
	}

	public function testAttachmentsAreDownloadableToo(): void
	{
		$fileId = $this->publicFile(['kind' => 'attachment']);

		$this->sentFile($this->guestGet($fileId));
		$this->assertSame(1, $this->downloadCount($fileId));
	}

	/*
	|--------------------------------------------------------------------------
	| Gates: everything that is not public ends in a 404
	|--------------------------------------------------------------------------
	*/

	public function testUnknownFileIsNotFound(): void
	{
		$this->assertNotFound(fn () => $this->guestGet(999999));
	}

	public function testThumbnailRowIsNotFound(): void
	{
		$fileId = $this->publicFile(['kind' => 'thumbnail']);

		$this->assertNotFound(fn () => $this->guestGet($fileId));
		$this->assertSame(0, $this->downloadCount($fileId));
	}

	public function testDraftItemIsNotFound(): void
	{
		$fileId = $this->publicFile([], ['status' => 'draft']);

		$this->assertNotFound(fn () => $this->guestGet($fileId));
	}

	public function testTrashedItemIsNotFound(): void
	{
		$fileId = $this->publicFile();
		$this->trashItem((int) $this->fetchFile($fileId)['item_id']);

		$this->assertNotFound(fn () => $this->guestGet($fileId));
	}

	public function testItemWithoutCollectionIsNotFound(): void
	{
		$fileId = $this->publicFile([], ['collection_id' => null]);

		$this->assertNotFound(fn () => $this->guestGet($fileId));
	}

	public function testItemInANonPublicCollectionIsNotFound(): void
	{
		$fileId = $this->publicFile();
		$this->db->table('collections')
			->where('id', $this->collectionId)
			->update(['visibility' => 'private']);

		$this->assertNotFound(fn () => $this->guestGet($fileId));
	}

	public function testMissingObjectIsNotFoundAndDoesNotCount(): void
	{
		$fileId = $this->publicFile([], [], null);

		$this->assertNotFound(fn () => $this->guestGet($fileId));
		$this->assertSame(0, $this->downloadCount($fileId));
	}

	/*
	|--------------------------------------------------------------------------
	| Per-file access
	|--------------------------------------------------------------------------
	*/

	public function testAuthenticatedFileSendsAGuestToTheLoginPage(): void
	{
		$fileId = $this->publicFile(['access' => 'authenticated']);

		$response = $this->guestGet($fileId);

		$this->assertTrue($response->isRedirect());
		$this->assertSame(url_to('login'), $response->getRedirectUrl());
		$response->assertSessionHas('error', 'Please log in to download this file.');
		$this->assertStringEndsWith("download/{$fileId}", (string) session()->getTempdata('beforeLoginUrl'));
		$this->assertSame(0, $this->downloadCount($fileId));
	}

	public function testAuthenticatedFileIsSentToAnyUserWithoutBeingCached(): void
	{
		$fileId = $this->publicFile(['access' => 'authenticated']);
		$reader = $this->createUser('user');

		$sent = $this->sentFile($this->actingAs($reader)->get("download/{$fileId}"));

		$this->assertSame('private, no-store', $sent->getHeaderLine('Cache-Control'));
		$this->assertSame(1, $this->downloadCount($fileId));
	}

	public function testPrivateFileIsForbiddenWithoutPrivateAccess(): void
	{
		$fileId = $this->publicFile(['access' => 'private']);
		$reader = $this->createUser('user');

		$response = $this->actingAs($reader)->get("download/{$fileId}");

		$response->assertStatus(403);
		$this->assertSame(self::DENIED_BODY, $response->response()->getBody());
		$this->assertSame(0, $this->downloadCount($fileId));
	}

	public function testPrivateFileIsForbiddenForAnotherAuthor(): void
	{
		$fileId = $this->publicFile(['access' => 'private']);
		$other  = $this->createUser('author');

		$this->actingAs($other)->get("download/{$fileId}")->assertStatus(403);
	}

	public function testPrivateFileIsSentToItsOwnerWithoutBeingCached(): void
	{
		$fileId = $this->publicFile(['access' => 'private']);
		$owner  = auth()->getProvider()->findById($this->ownerId);

		$sent = $this->sentFile($this->actingAs($owner)->get("download/{$fileId}"));

		$this->assertSame('private, no-store', $sent->getHeaderLine('Cache-Control'));
		$this->assertSame(1, $this->downloadCount($fileId));
	}

	public function testPrivateFileRequiresLoginForAGuest(): void
	{
		$fileId = $this->publicFile(['access' => 'private']);

		$response = $this->guestGet($fileId);

		$this->assertSame(url_to('login'), $response->getRedirectUrl());
	}

	/*
	|--------------------------------------------------------------------------
	| Remote disk (S3)
	|--------------------------------------------------------------------------
	*/

	public function testRemoteDiskRedirectsToASignedAttachmentUrl(): void
	{
		$fileId = $this->publicFile(['original_name' => 'report.pdf', 'mime_type' => 'application/pdf'], [], null);
		$this->useRemoteDisk();

		$response = $this->guestGet($fileId);

		$this->assertSame(self::SIGNED_URL, $response->getRedirectUrl());
		$this->assertStringStartsWith('attachment', $this->remoteOptions['ResponseContentDisposition']);
		$this->assertStringContainsString('report.pdf', $this->remoteOptions['ResponseContentDisposition']);
		$this->assertSame('application/pdf', $this->remoteOptions['ResponseContentType']);
		// The framework default for redirects, left as it is.
		$this->assertSame('no-store, max-age=0, no-cache', $response->response()->getHeaderLine('Cache-Control'));
		$this->assertSame(1, $this->downloadCount($fileId));
	}

	public function testRemoteRedirectForANonPublicFileIsNotCached(): void
	{
		$fileId = $this->publicFile(['access' => 'authenticated'], [], null);
		$this->useRemoteDisk();

		$response = $this->actingAs($this->createUser('user'))->get("download/{$fileId}");

		$this->assertSame(self::SIGNED_URL, $response->getRedirectUrl());
		$this->assertSame('private, no-store', $response->response()->getHeaderLine('Cache-Control'));
	}

	public function testRemoteDiskWithoutASignedUrlIsUnavailableAndDoesNotCount(): void
	{
		$fileId = $this->publicFile([], [], null);
		$this->useRemoteDisk(null);

		$this->guestGet($fileId)->assertStatus(503);
		$this->assertSame(0, $this->downloadCount($fileId));
	}

	public function testStorageFailureIsUnavailableAndDoesNotCount(): void
	{
		$fileId = $this->publicFile([], [], null);
		$this->useRemoteDisk(self::SIGNED_URL, true);

		$this->guestGet($fileId)->assertStatus(503);
		$this->assertSame(0, $this->downloadCount($fileId));
	}
}
