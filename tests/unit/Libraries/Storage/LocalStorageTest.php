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
			$this->tempRoot . DIRECTORY_SEPARATOR . 'storage'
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

	/**
	 * Write test content through a stream.
	 */
	private function writeFile(
		string $path,
		string $content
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

			$this->storage->writeStream($path, $stream);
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
}
