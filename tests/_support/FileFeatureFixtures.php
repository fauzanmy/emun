<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Libraries\Storage\StorageManager;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Config\Storage;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Storage and file fixtures for dashboard file feature tests.
 *
 * Use together with ItemFeatureFixtures. The storage service is replaced
 * by a local disk in a temporary directory, so no real upload folder is
 * touched.
 */
trait FileFeatureFixtures
{
	private string $storageBase;

	private StorageManager $storage;

	protected function setUpFileFixtures(): void
	{
		$this->storageBase = sys_get_temp_dir() . '/emun-files-' . bin2hex(random_bytes(4));
		mkdir($this->storageBase . '/in', 0775, true);

		$config                                = new Storage();
		$config->default                       = 'local';
		$config->disks['local']['root']        = $this->storageBase . '/protected';
		$config->disks['local']['public_root'] = $this->storageBase . '/public';

		$this->storage = new StorageManager($config);
		Services::injectMock('storage', $this->storage);
	}

	protected function tearDownFileFixtures(): void
	{
		Services::resetSingle('storage');
		$this->removeDirectory($this->storageBase);
	}

	/**
	 * Write an object to the test disk and return its relative path.
	 */
	private function storeObject(string $contents, string $path): string
	{
		$stream = fopen('php://memory', 'r+b');
		fwrite($stream, $contents);
		rewind($stream);

		try {
			$this->storage->disk('local')->writeStream($path, $stream);
		} finally {
			fclose($stream);
		}

		return $path;
	}

	private function objectExists(string $path): bool
	{
		return $this->storage->disk('local')->exists($path);
	}

	/**
	 * Insert an item_files row (and by default its stored object).
	 *
	 * @param array<string, mixed> $overrides
	 */
	private function createFile(int $itemId, array $overrides = [], ?string $contents = '%PDF-1.4 test'): int
	{
		$row = array_merge([
			'item_id'       => $itemId,
			'kind'          => 'attachment',
			'original_name' => 'report.pdf',
			'stored_name'   => bin2hex(random_bytes(8)) . '.pdf',
			'is_primary'    => false,
			'access'        => 'public',
			'disk'          => 'local',
			'mime_type'     => 'application/pdf',
			'extension'     => 'pdf',
			'file_size'     => 13,
			'checksum'      => str_repeat('a', 64),
			'created_at'    => date('Y-m-d H:i:s'),
		], $overrides);

		$row['path'] ??= 'pdf/' . date('Y/m') . '/' . $row['stored_name'];

		if ($contents !== null) {
			$this->storeObject($contents, $row['path']);
		}

		$this->db->table('item_files')->insert($row);

		return (int) $this->db->insertID();
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private function fetchFile(int $id): ?array
	{
		return $this->db->table('item_files')
			->where('id', $id)
			->get()
			->getRowArray();
	}

	/**
	 * @return list<array<string, mixed>>
	 */
	private function itemFiles(int $itemId): array
	{
		return $this->db->table('item_files')
			->where('item_id', $itemId)
			->orderBy('id', 'ASC')
			->get()
			->getResultArray();
	}

	private function flagSet(mixed $value): bool
	{
		return in_array($value, [true, 1, '1', 't', 'true'], true);
	}

	/**
	 * A temporary file that passes isValid() outside a real HTTP upload.
	 */
	private function fakeUpload(string $contents, string $clientName): UploadedFile
	{
		$path = $this->storageBase . '/in/' . bin2hex(random_bytes(6));
		file_put_contents($path, $contents);

		return new class ($path, $clientName, null, (int) filesize($path), UPLOAD_ERR_OK) extends UploadedFile {
			public function isValid(): bool
			{
				return true;
			}
		};
	}

	private function pdfContents(): string
	{
		return "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";
	}

	private function jpegContents(int $width = 800, int $height = 600): string
	{
		$image = imagecreatetruecolor($width, $height);
		imagefill($image, 0, 0, imagecolorallocate($image, 30, 120, 200));

		ob_start();
		imagejpeg($image, null, 85);
		$binary = (string) ob_get_clean();
		imagedestroy($image);

		return $binary;
	}

	/**
	 * Assert that a GET ends in a 404, whether the framework rethrows
	 * PageNotFoundException in tests or renders it.
	 */
	private function assertGetNotFound(User $user, string $path): void
	{
		try {
			$response = $this->actingAs($user)->get($path);
		} catch (PageNotFoundException) {
			$this->addToAssertionCount(1);

			return;
		}

		$this->assertSame(
			404,
			$response->response()->getStatusCode(),
			sprintf('GET /%s should end in a 404.', $path)
		);
	}

	/**
	 * A streamed file response: assert it and build its headers, which
	 * DownloadResponse only adds when it is sent.
	 */
	private function sentFile(TestResponse $response): DownloadResponse
	{
		$download = $response->response();

		$this->assertInstanceOf(DownloadResponse::class, $download);
		$this->assertSame(200, $download->getStatusCode());

		$download->buildHeaders();

		return $download;
	}

	private function assertRedirectToRoute(TestResponse $response, string $route, mixed ...$params): void
	{
		$this->assertTrue(
			$response->isRedirect(),
			sprintf('Expected a redirect, got HTTP %d.', $response->response()->getStatusCode())
		);

		$this->assertSame(url_to($route, ...$params), $response->getRedirectUrl());
	}

	private function removeDirectory(string $directory): void
	{
		if (! is_dir($directory)) {
			return;
		}

		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);

		foreach ($iterator as $entry) {
			$entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
		}

		rmdir($directory);
	}
}
