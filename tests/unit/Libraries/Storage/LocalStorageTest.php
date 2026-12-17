<?php

use App\Libraries\Storage\LocalStorage;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class LocalStorageTest extends CIUnitTestCase
{
	private string $tempRoot;

	private LocalStorage $storage;

	protected function setUp(): void
	{
		parent::setUp();

		$this->tempRoot = sys_get_temp_dir()
			. DIRECTORY_SEPARATOR
			. 'emun-storage-test-'
			. bin2hex(random_bytes(8));

		mkdir($this->tempRoot, 0750, true);

		$this->storage = new LocalStorage(
			$this->tempRoot . DIRECTORY_SEPARATOR . 'storage',
			$this->tempRoot . DIRECTORY_SEPARATOR . 'public'
		);
	}

	protected function tearDown(): void
	{
		$this->removeDirectory($this->tempRoot);

		parent::tearDown();
	}

	public function testCreatesStorageRootWhenMissing(): void
	{
		$this->assertDirectoryExists(
			$this->tempRoot . DIRECTORY_SEPARATOR . 'storage'
		);
	}

	public function testWritesAndReadsStream(): void
	{
		$content = 'Hello Emun Storage';

		$this->writeFile('documents/test.txt', $content);

		$this->assertTrue(
			$this->storage->exists('documents/test.txt')
		);

		$stream = $this->storage->readStream(
			'documents/test.txt'
		);

		try {
			$this->assertSame(
				$content,
				stream_get_contents($stream)
			);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
	}

	public function testChecksFileExistence(): void
	{
		$this->assertFalse(
			$this->storage->exists('missing.txt')
		);

		$this->writeFile('existing.txt', 'Emun');

		$this->assertTrue(
			$this->storage->exists('existing.txt')
		);
	}

	public function testReturnsMimeType(): void
	{
		$this->writeFile(
			'documents/test.txt',
			'Plain text content'
		);

		$mimeType = $this->storage->mimeType(
			'documents/test.txt'
		);

		$this->assertNotEmpty($mimeType);
		$this->assertStringContainsString('text/', $mimeType);
	}

	public function testReturnsFileSize(): void
	{
		$content = 'Emun Storage';

		$this->writeFile('test.txt', $content);

		$this->assertSame(
			strlen($content),
			$this->storage->fileSize('test.txt')
		);
	}

	public function testDeletesFile(): void
	{
		$this->writeFile('test.txt', 'Delete me');

		$this->assertTrue(
			$this->storage->exists('test.txt')
		);

		$this->storage->delete('test.txt');

		$this->assertFalse(
			$this->storage->exists('test.txt')
		);
	}

	public function testDeletingMissingFileDoesNotFail(): void
	{
		$this->storage->delete('missing.txt');

		$this->assertFalse(
			$this->storage->exists('missing.txt')
		);
	}

	public function testReturnsAbsoluteLocalPath(): void
	{
		$this->writeFile('documents/test.txt', 'Emun');

		$path = $this->storage->localPath(
			'documents/test.txt'
		);

		$this->assertNotNull($path);
		$this->assertFileExists($path);
		$this->assertSame(
			realpath(
				$this->tempRoot
				. DIRECTORY_SEPARATOR
				. 'storage'
				. DIRECTORY_SEPARATOR
				. 'documents'
				. DIRECTORY_SEPARATOR
				. 'test.txt'
			),
			$path
		);
	}

	public function testReturnsNullForMissingLocalPath(): void
	{
		$this->assertNull(
			$this->storage->localPath('missing.txt')
		);
	}

	public function testTemporaryUrlReturnsNull(): void
	{
		$expiresAt = new DateTimeImmutable('+10 minutes');

		$this->assertNull(
			$this->storage->temporaryUrl(
				'test.txt',
				$expiresAt
			)
		);
	}

	public function testRejectsPathTraversal(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->storage->exists('../outside.txt');
	}

	public function testRejectsAbsolutePath(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->storage->exists('/etc/passwd');
	}

	public function testRejectsWindowsPathSeparator(): void
	{
		$this->expectException(InvalidArgumentException::class);

		$this->storage->exists('documents\\test.txt');
	}

	public function testRejectsUnreadableStream(): void
	{
		$file = $this->tempRoot
			. DIRECTORY_SEPARATOR
			. 'write-only.txt';

		$stream = fopen($file, 'w');

		try {
			$this->expectException(InvalidArgumentException::class);

			$this->storage->writeStream(
				'test.txt',
				$stream
			);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
	}

	public function testExistsDetectsFileInPublicRoot(): void
	{
		$path = 'thumbnails/2026/12/exists.webp';

		$this->writeFile($path, 'Public content', 'public');

		$this->assertTrue($this->storage->exists($path));
	}

	public function testReturnsMimeTypeForPublicThumbnail(): void
	{
		$path = 'thumbnails/2026/12/mime.txt';

		$this->writeFile($path, 'Plain text content', 'public');

		$mimeType = $this->storage->mimeType($path);

		$this->assertStringContainsString('text/', $mimeType);
	}

	public function testReturnsFileSizeForPublicThumbnail(): void
	{
		$path = 'thumbnails/2026/12/size.txt';
		$content = 'Public thumbnail content';

		$this->writeFile($path, $content, 'public');

		$this->assertSame(
			strlen($content),
			$this->storage->fileSize($path)
		);
	}

	public function testReturnsAbsoluteLocalPathForPublicThumbnail(): void
	{
		$path = 'thumbnails/2026/12/local-path.webp';

		$this->writeFile($path, 'Public content', 'public');

		$localPath = $this->storage->localPath($path);

		$expectedPath = realpath(
			$this->tempRoot . '/public/' . $path
		);

		$this->assertNotNull($localPath);
		$this->assertSame($expectedPath, $localPath);
	}

	public function testDeletesPublicThumbnail(): void
	{
		$path = 'thumbnails/2026/12/delete.webp';

		$this->writeFile($path, 'Public content', 'public');

		$publicPath = $this->tempRoot . '/public/' . $path;

		$this->assertFileExists($publicPath);

		$this->storage->delete($path);

		$this->assertFileDoesNotExist($publicPath);
		$this->assertFalse($this->storage->exists($path));
	}

	public function testSetVisibilityMovesProtectedThumbnailToPublicRoot(): void
	{
		$path = 'thumbnails/2026/12/move-public.webp';

		$this->writeFile($path, 'Thumbnail content');

		$protectedPath = $this->tempRoot . '/storage/' . $path;
		$publicPath = $this->tempRoot . '/public/' . $path;

		$this->storage->setVisibility($path, 'public');

		$this->assertFileExists($publicPath);
		$this->assertFileDoesNotExist($protectedPath);
		$this->assertSame(
			'Thumbnail content',
			file_get_contents($publicPath)
		);
	}

	public function testSetVisibilityMovesPublicThumbnailToProtectedRoot(): void
	{
		$path = 'thumbnails/2026/12/move-private.webp';

		$this->writeFile($path, 'Thumbnail content', 'public');

		$protectedPath = $this->tempRoot . '/storage/' . $path;
		$publicPath = $this->tempRoot . '/public/' . $path;

		$this->storage->setVisibility($path, 'private');

		$this->assertFileExists($protectedPath);
		$this->assertFileDoesNotExist($publicPath);
		$this->assertSame(
			'Thumbnail content',
			file_get_contents($protectedPath)
		);
	}

	public function testSetVisibilityAuthenticatedUsesProtectedRoot(): void
	{
		$path = 'thumbnails/2026/12/authenticated.webp';

		$this->writeFile($path, 'Authenticated content', 'public');

		$protectedPath = $this->tempRoot . '/storage/' . $path;
		$publicPath = $this->tempRoot . '/public/' . $path;

		$this->storage->setVisibility($path, 'authenticated');

		$this->assertFileExists($protectedPath);
		$this->assertFileDoesNotExist($publicPath);
	}

	public function testSetVisibilityPublicCleansProtectedDuplicate(): void
	{
		$path = 'thumbnails/2026/12/duplicate-public.webp';

		$protectedPath = $this->tempRoot . '/storage/' . $path;
		$publicPath = $this->tempRoot . '/public/' . $path;

		mkdir(dirname($protectedPath), 0750, true);
		mkdir(dirname($publicPath), 0750, true);

		file_put_contents($protectedPath, 'Protected content');
		file_put_contents($publicPath, 'Old public content');

		$this->storage->setVisibility($path, 'public');

		$this->assertFileExists($publicPath);
		$this->assertFileDoesNotExist($protectedPath);
		$this->assertSame(
			'Protected content',
			file_get_contents($publicPath)
		);
	}

	public function testSetVisibilityPrivateCleansPublicDuplicate(): void
	{
		$path = 'thumbnails/2026/12/duplicate-private.webp';

		$protectedPath = $this->tempRoot . '/storage/' . $path;
		$publicPath = $this->tempRoot . '/public/' . $path;

		mkdir(dirname($protectedPath), 0750, true);
		mkdir(dirname($publicPath), 0750, true);

		file_put_contents($protectedPath, 'Protected content');
		file_put_contents($publicPath, 'Public content');

		$this->storage->setVisibility($path, 'private');

		$this->assertFileExists($protectedPath);
		$this->assertFileDoesNotExist($publicPath);
		$this->assertSame(
			'Protected content',
			file_get_contents($protectedPath)
		);
	}

	public function testPublicThumbnailDirectoriesAreWorldReadable(): void
	{
		$path = 'thumbnails/2026/12/perm.webp';

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, 'x');
		rewind($stream);

		try {
			$this->storage->writeStream($path, $stream, ['visibility' => 'public']);
		} finally {
			fclose($stream);
		}

		$publicDir = $this->tempRoot . '/public/thumbnails/2026/12';

		$this->assertSame(0755, fileperms($publicDir) & 0777);
		$this->assertSame(0644, fileperms($publicDir . '/perm.webp') & 0777);
	}

	/**
	 * Write test content through a stream.
	 */
	private function writeFile(
		string $path,
		string $content,
		string $visibility = 'private'
	): void {
		$stream = fopen('php://temp', 'w+b');

		if ($stream === false) {
			throw new RuntimeException(
				'Unable to create temporary stream.'
			);
		}

		try {
			fwrite($stream, $content);
			rewind($stream);

			$this->storage->writeStream($path, $stream, [
				'visibility' => $visibility,
			]);
		} finally {
			fclose($stream);
		}
	}

	/**
	 * Recursively remove a temporary directory.
	 */
	private function removeDirectory(string $directory): void
	{
		if (! is_dir($directory)) {
			return;
		}

		$iterator = new FilesystemIterator(
			$directory,
			FilesystemIterator::SKIP_DOTS
		);

		foreach ($iterator as $item) {
			$path = $item->getPathname();

			if ($item->isDir() && ! $item->isLink()) {
				$this->removeDirectory($path);
				continue;
			}

			unlink($path);
		}

		rmdir($directory);
	}


	public function testRejectsSymbolicLinkDirectory(): void
	{
		if (! function_exists('symlink')) {
			$this->markTestSkipped('Symlink is not supported.');
		}

		$outside = $this->tempRoot . '/outside';

		mkdir($outside, 0750, true);

		file_put_contents(
			$outside . '/secret.txt',
			'Private data'
		);

		$link = $this->tempRoot
			. '/storage'
			. '/linked';

		if (! symlink($outside, $link)) {
			$this->markTestSkipped(
				'Unable to create symbolic link.'
			);
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage(
			'Storage path must not contain symbolic links.'
		);

		$this->storage->exists('linked/secret.txt');
	}

	public function testLocalPathReturnsNullForSymbolicLink(): void
	{
		if (! function_exists('symlink')) {
			$this->markTestSkipped('Symlink is not supported.');
		}

		$outside = $this->tempRoot . '/outside';

		mkdir($outside, 0750, true);

		file_put_contents(
			$outside . '/secret.txt',
			'Private data'
		);

		$link = $this->tempRoot
			. '/storage'
			. '/linked.txt';

		if (! symlink($outside . '/secret.txt', $link)) {
			$this->markTestSkipped(
				'Unable to create symbolic link.'
			);
		}

		$this->assertNull(
			$this->storage->localPath('linked.txt')
		);
	}

	public function testGeneratesPublicUrlForThumbnail(): void
	{
		$url = $this->storage->publicUrl(
			'thumbnails/2026/12/example file.webp'
		);

		$this->assertSame(
			base_url('uploads/thumbnails/2026/12/example%20file.webp'),
			$url
		);
	}

	public function testReturnsNullForNonThumbnailPublicUrl(): void
	{
		$this->assertNull(
			$this->storage->publicUrl('items/original.pdf')
		);
	}

	public function testReturnsNullWhenPublicRootIsNotConfigured(): void
	{
		$storage = new LocalStorage(
			$this->tempRoot . DIRECTORY_SEPARATOR . 'protected-only'
		);

		$this->assertNull(
			$storage->publicUrl('thumbnails/example.webp')
		);
	}

	public function testDeleteRemovesDuplicateFilesFromBothRoots(): void
	{
		$path = 'thumbnails/duplicate.txt';

		$protectedPath = $this->tempRoot
			. '/storage/'
			. $path;

		$publicPath = $this->tempRoot
			. '/public/'
			. $path;

		mkdir(dirname($protectedPath), 0750, true);
		mkdir(dirname($publicPath), 0750, true);

		file_put_contents($protectedPath, 'Protected copy');
		file_put_contents($publicPath, 'Public copy');

		$this->storage->delete($path);

		$this->assertFileDoesNotExist($protectedPath);
		$this->assertFileDoesNotExist($publicPath);
	}

	public function testWritesPublicThumbnailToPublicRoot(): void
	{
		$path = 'thumbnails/2026/12/test.webp';

		$protectedPath = $this->tempRoot
			. '/storage/'
			. $path;

		$publicPath = $this->tempRoot
			. '/public/'
			. $path;

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, 'Public thumbnail content');
		rewind($stream);

		try {
			$this->storage->writeStream($path, $stream, [
				'visibility' => 'public',
			]);
		} finally {
			fclose($stream);
		}

		$this->assertFileExists($publicPath);
		$this->assertFileDoesNotExist($protectedPath);
		$this->assertSame(
			'Public thumbnail content',
			file_get_contents($publicPath)
		);
	}

	public function testWritesNonThumbnailToProtectedRootWhenPublicVisibilityRequested(): void
	{
		$path = 'documents/2026/12/test.pdf';

		$protectedPath = $this->tempRoot
			. '/storage/'
			. $path;

		$publicPath = $this->tempRoot
			. '/public/'
			. $path;

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, 'Document content');
		rewind($stream);

		try {
			$this->storage->writeStream($path, $stream, [
				'visibility' => 'public',
			]);
		} finally {
			fclose($stream);
		}

		$this->assertFileExists($protectedPath);
		$this->assertFileDoesNotExist($publicPath);
		$this->assertSame(
			'Document content',
			file_get_contents($protectedPath)
		);
	}

	public function testRewritePrivateThumbnailRemovesOldPublicCopy(): void
	{
		$path = 'thumbnails/2026/12/rewrite.webp';

		$protectedPath = $this->tempRoot
			. '/storage/'
			. $path;

		$publicPath = $this->tempRoot
			. '/public/'
			. $path;

		mkdir(dirname($publicPath), 0750, true);
		file_put_contents($publicPath, 'Old public content');

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, 'New private content');
		rewind($stream);

		try {
			$this->storage->writeStream($path, $stream, [
				'visibility' => 'private',
			]);
		} finally {
			fclose($stream);
		}

		$this->assertFileExists($protectedPath);
		$this->assertFileDoesNotExist($publicPath);
		$this->assertSame(
			'New private content',
			file_get_contents($protectedPath)
		);
	}

	public function testRewritePublicThumbnailRemovesOldProtectedCopy(): void
	{
		$path = 'thumbnails/2026/12/rewrite-public.webp';

		$protectedPath = $this->tempRoot
			. '/storage/'
			. $path;

		$publicPath = $this->tempRoot
			. '/public/'
			. $path;

		mkdir(dirname($protectedPath), 0750, true);
		file_put_contents($protectedPath, 'Old protected content');

		$stream = fopen('php://temp', 'r+');
		fwrite($stream, 'New public content');
		rewind($stream);

		try {
			$this->storage->writeStream($path, $stream, [
				'visibility' => 'public',
			]);
		} finally {
			fclose($stream);
		}

		$this->assertFileExists($publicPath);
		$this->assertFileDoesNotExist($protectedPath);
		$this->assertSame(
			'New public content',
			file_get_contents($publicPath)
		);
	}

	public function testReadsPublicThumbnailFromPublicRoot(): void
	{
		$path = 'thumbnails/2026/12/read.webp';

		$publicPath = $this->tempRoot
			. '/public/'
			. $path;

		mkdir(dirname($publicPath), 0750, true);
		file_put_contents($publicPath, 'Public thumbnail content');

		$stream = $this->storage->readStream($path);

		try {
			$this->assertSame(
				'Public thumbnail content',
				stream_get_contents($stream)
			);
		} finally {
			if (is_resource($stream)) {
				fclose($stream);
			}
		}
	}
}
