<?php

declare(strict_types=1);

namespace App\Libraries\Files;

use App\Libraries\Storage\StorageManager;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use League\Flysystem\FilesystemException;

/**
 * Sends a stored item file to the browser for the dashboard.
 *
 * A local disk streams the file; a remote disk (S3) redirects to a
 * temporary URL that expires after five minutes. The caller checks
 * access first.
 */
final class StoredFileResponder
{
	/**
	 * Types a browser may show instead of downloading.
	 */
	private const INLINE_TYPES = [
		'image/jpeg',
		'image/png',
		'image/gif',
		'image/webp',
		'application/pdf',
	];

	private StorageManager $storage;

	public function __construct(?StorageManager $storage = null)
	{
		$this->storage = $storage ?? service('storage');
	}

	/**
	 * Show the file inline when the browser can display its type,
	 * otherwise download it.
	 *
	 * @param array<string, mixed> $file An item_files row.
	 *
	 * @throws PageNotFoundException When the stored object is missing.
	 */
	public function view(array $file, ResponseInterface $response): ResponseInterface
	{
		return $this->send($file, $response, true, 'file');
	}

	/**
	 * Always download the file.
	 *
	 * @param array<string, mixed> $file         An item_files row.
	 * @param string               $fallbackName Name sent when the stored one is empty.
	 *
	 * @throws PageNotFoundException When the stored object is missing.
	 */
	public function download(array $file, ResponseInterface $response, string $fallbackName = 'file'): ResponseInterface
	{
		return $this->send($file, $response, false, $fallbackName);
	}

	/**
	 * @param array<string, mixed> $file
	 */
	private function send(array $file, ResponseInterface $response, bool $inlineAllowed, string $fallbackName): ResponseInterface
	{
		$action = $inlineAllowed ? 'view' : 'download';

		try {
			$disk = $this->storage->disk(! empty($file['disk']) ? $file['disk'] : 'local');
			$path = $file['path'];

			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$filename  = FileNames::sanitize((string) ($file['original_name'] ?? ''), $fallbackName);
			$localPath = $disk->localPath($path);

			if ($localPath !== null) {
				return $this->stream($localPath, $filename, $response, $inlineAllowed);
			}

			// Remote disk: trust the stored type, the object is not local.
			$mimeType    = strtolower($file['mime_type'] ?? 'application/octet-stream');
			$disposition = $inlineAllowed && $this->isInline($mimeType) ? 'inline' : 'attachment';

			$url = $disk->temporaryUrl($path, new DateTimeImmutable('+5 minutes'), [
				'ResponseContentDisposition' => ContentDisposition::header($filename, $disposition),
				'ResponseContentType'        => $mimeType,
			]);

			if ($url === null) {
				log_message('error', "Unable to generate temporary {$action} URL for file {fileId}.", [
					'fileId' => $file['id'],
				]);

				return $response->setStatusCode(503);
			}

			return redirect()->to($url);
		} catch (FilesystemException $e) {
			log_message('error', "Unable to {$action} stored file {fileId}: {message}", [
				'fileId'  => $file['id'],
				'message' => $e->getMessage(),
			]);

			return $response->setStatusCode(503);
		}
	}

	/**
	 * Local disk: detect the type from the content, never from the record.
	 */
	private function stream(string $localPath, string $filename, ResponseInterface $response, bool $inlineAllowed): ResponseInterface
	{
		if (! is_file($localPath) || ! is_readable($localPath)) {
			throw PageNotFoundException::forPageNotFound();
		}

		$download = $response->download($localPath, null)
			->setFileName($filename)
			->setHeader('X-Content-Type-Options', 'nosniff');

		if (! $inlineAllowed) {
			return $download;
		}

		$mimeType = MimeDetector::detect($localPath) ?? 'application/octet-stream';

		if (! $this->isInline($mimeType)) {
			return $download;
		}

		return $download->setContentType($mimeType, '')->inline();
	}

	private function isInline(string $mimeType): bool
	{
		return in_array($mimeType, self::INLINE_TYPES, true);
	}
}
