<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Files;

use App\Libraries\Files\StoredFileResponder;
use App\Libraries\Storage\StorageInterface;
use App\Libraries\Storage\StorageManager;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\Response;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;
use League\Flysystem\UnableToCheckExistence;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The remote (S3) branch has no feature test, so it is pinned here.
 * The local branch is covered end to end by FileControllerTest.
 *
 * @internal
 */
final class StoredFileResponderTest extends CIUnitTestCase
{
	private const URL = 'https://bucket.example.test/signed';

	private StorageInterface&MockObject $disk;

	private StorageManager&MockObject $storage;

	/** @var array<string, mixed>|null */
	private ?array $urlOptions = null;

	private ?string $requestedDisk = null;

	protected function setUp(): void
	{
		parent::setUp();

		$this->disk    = $this->createMock(StorageInterface::class);
		$this->storage = $this->createMock(StorageManager::class);

		$this->storage->method('disk')->willReturnCallback(function (?string $name) {
			$this->requestedDisk = $name;

			return $this->disk;
		});
	}

	private function responder(): StoredFileResponder
	{
		return new StoredFileResponder($this->storage);
	}

	private function response(): Response
	{
		return new Response(new App());
	}

	/**
	 * A remote object: it exists, has no local path and gets a signed URL.
	 */
	private function remoteObject(?string $url = self::URL): void
	{
		$this->disk->method('exists')->willReturn(true);
		$this->disk->method('localPath')->willReturn(null);
		$this->disk->method('temporaryUrl')->willReturnCallback(function (string $path, $expires, array $options) use ($url) {
			$this->urlOptions = $options;

			return $url;
		});
	}

	/**
	 * @param array<string, mixed> $overrides
	 *
	 * @return array<string, mixed>
	 */
	private function file(array $overrides = []): array
	{
		return array_merge([
			'id'            => 7,
			'disk'          => 's3',
			'path'          => 'pdf/2026/12/abc.pdf',
			'original_name' => 'C:\\docs\\report.pdf',
			'mime_type'     => 'application/pdf',
		], $overrides);
	}

	public function testRemoteViewOfAPdfRedirectsToAnInlineUrl(): void
	{
		$this->remoteObject();

		$response = $this->responder()->view($this->file(), $this->response());

		$this->assertInstanceOf(RedirectResponse::class, $response);
		$this->assertSame(self::URL, $response->getHeaderLine('Location'));
		$this->assertSame('s3', $this->requestedDisk);
		$this->assertStringStartsWith('inline', $this->urlOptions['ResponseContentDisposition']);
		$this->assertStringContainsString('report.pdf', $this->urlOptions['ResponseContentDisposition']);
		$this->assertStringNotContainsString('docs', $this->urlOptions['ResponseContentDisposition']);
		$this->assertSame('application/pdf', $this->urlOptions['ResponseContentType']);
	}

	public function testRemoteViewLowersTheStoredType(): void
	{
		$this->remoteObject();

		$this->responder()->view($this->file(['mime_type' => 'IMAGE/PNG']), $this->response());

		$this->assertSame('image/png', $this->urlOptions['ResponseContentType']);
		$this->assertStringStartsWith('inline', $this->urlOptions['ResponseContentDisposition']);
	}

	public function testRemoteViewOfAnotherTypeIsAnAttachment(): void
	{
		$this->remoteObject();

		$this->responder()->view($this->file(['mime_type' => 'application/zip']), $this->response());

		$this->assertStringStartsWith('attachment', $this->urlOptions['ResponseContentDisposition']);
		$this->assertSame('application/zip', $this->urlOptions['ResponseContentType']);
	}

	public function testRemoteDownloadIsAlwaysAnAttachment(): void
	{
		$this->remoteObject();

		$response = $this->responder()->download($this->file(), $this->response());

		$this->assertSame(self::URL, $response->getHeaderLine('Location'));
		$this->assertStringStartsWith('attachment', $this->urlOptions['ResponseContentDisposition']);
		$this->assertSame('application/pdf', $this->urlOptions['ResponseContentType']);
	}

	public function testRemoteWithoutAStoredTypeSendsOctetStream(): void
	{
		$this->remoteObject();

		$this->responder()->view($this->file(['mime_type' => null]), $this->response());

		$this->assertSame('application/octet-stream', $this->urlOptions['ResponseContentType']);
		$this->assertStringStartsWith('attachment', $this->urlOptions['ResponseContentDisposition']);
	}

	public function testAnEmptyNameFallsBackToFileOrTheGivenName(): void
	{
		$this->remoteObject();

		$this->responder()->download($this->file(['original_name' => '']), $this->response());
		$this->assertStringContainsString('filename="file"', $this->urlOptions['ResponseContentDisposition']);

		$this->responder()->download($this->file(['original_name' => null]), $this->response(), 'download');
		$this->assertStringContainsString('filename="download"', $this->urlOptions['ResponseContentDisposition']);
	}

	public function testNoTemporaryUrlIsAServiceUnavailable(): void
	{
		$this->remoteObject(null);

		$this->assertSame(503, $this->responder()->view($this->file(), $this->response())->getStatusCode());
		$this->assertSame(503, $this->responder()->download($this->file(), $this->response())->getStatusCode());
	}

	public function testAStorageFailureIsAServiceUnavailable(): void
	{
		$this->disk->method('exists')->willThrowException(UnableToCheckExistence::forLocation('pdf/x.pdf'));

		$this->assertSame(503, $this->responder()->view($this->file(), $this->response())->getStatusCode());
		$this->assertSame(503, $this->responder()->download($this->file(), $this->response())->getStatusCode());
	}

	public function testAMissingObjectIsNotFound(): void
	{
		$this->disk->method('exists')->willReturn(false);

		$this->expectException(PageNotFoundException::class);

		$this->responder()->download($this->file(), $this->response());
	}

	public function testAnEmptyDiskNameMeansTheLocalDisk(): void
	{
		$this->remoteObject();

		$this->responder()->download($this->file(['disk' => '']), $this->response());

		$this->assertSame('local', $this->requestedDisk);
	}

	public function testALocalPathThatIsNotReadableIsNotFound(): void
	{
		$this->disk->method('exists')->willReturn(true);
		$this->disk->method('localPath')->willReturn('/nonexistent/emun/abc.pdf');

		$this->expectException(PageNotFoundException::class);

		$this->responder()->view($this->file(), $this->response());
	}

	public function testALocalFileIsStreamed(): void
	{
		$path = tempnam(sys_get_temp_dir(), 'emun-responder-');
		file_put_contents($path, "%PDF-1.4\n%%EOF\n");

		try {
			$this->disk->method('exists')->willReturn(true);
			$this->disk->method('localPath')->willReturn($path);

			$response = $this->responder()->view($this->file(), $this->response());

			$this->assertInstanceOf(DownloadResponse::class, $response);
			$response->buildHeaders();
			$this->assertStringStartsWith('inline', $response->getHeaderLine('Content-Disposition'));
			$this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
		} finally {
			unlink($path);
		}
	}
}
