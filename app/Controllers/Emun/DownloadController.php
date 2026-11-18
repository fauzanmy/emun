<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemCounterModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use DateTimeImmutable;
use League\Flysystem\FilesystemException;

class DownloadController extends BaseController
{
	/**
	 * Download a publicly accessible item file.
	 */
	public function download(int $fileId)
	{
		$fileModel       = new ItemFileModel();
		$itemModel       = new ItemModel();
		$collectionModel = new CollectionModel();

		$file = $fileModel
			->where('id', $fileId)
			->whereIn('kind', ItemFileModel::PUBLIC_KINDS)
			->first();

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$item = $itemModel
			->where('id', $file['item_id'])
			->where('status', 'published')
			->first();

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$collection = $collectionModel
			->where('id', $item['collection_id'])
			->where('visibility', 'public')
			->first();

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		try {
			$diskName = ! empty($file['disk'])
				? $file['disk']
				: 'local';

			$disk = service('storage')->disk($diskName);
			$path = $file['path'];

			// Verify that the stored object exists.
			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$filename = $this->sanitizeDownloadFilename(
				$file['original_name'] ?? 'download'
			);

			// Local storage: use the native CodeIgniter download response.
			$localPath = $disk->localPath($path);

			if ($localPath !== null) {
				if (! is_file($localPath) || ! is_readable($localPath)) {
					throw PageNotFoundException::forPageNotFound();
				}

				$counterModel = new ItemCounterModel();

				$counterModel->incrementDownload(
					(int) $item['id']
				);

				return $this->response
					->download($localPath, null)
					->setFileName($filename)
					->setHeader('X-Content-Type-Options', 'nosniff');
			}

			// Remote storage: prepare a safe Content-Disposition header.
			$asciiFilename = preg_replace(
				'/[^\x20-\x7E]/',
				'_',
				$filename
			) ?? 'download';

			$asciiFilename = str_replace(
				['\\', '"'],
				'_',
				$asciiFilename
			);

			$contentDisposition = sprintf(
				'attachment; filename="%s"; filename*=UTF-8\'\'%s',
				$asciiFilename,
				rawurlencode($filename)
			);

			// Generate a temporary URL valid for five minutes.
			$url = $disk->temporaryUrl(
				$path,
				new DateTimeImmutable('+5 minutes'),
				[
					'ResponseContentDisposition' => $contentDisposition,
					'ResponseContentType' => $file['mime_type']
						?? 'application/octet-stream',
				]
			);

			if ($url === null) {
				log_message(
					'error',
					'Unable to generate temporary download URL for file {fileId}.',
					['fileId' => $fileId]
				);

				return $this->response->setStatusCode(503);
			}

			// Increment the counter after the URL is successfully generated.
			$counterModel = new ItemCounterModel();

			$counterModel->incrementDownload(
				(int) $item['id']
			);

			return redirect()->to($url);

		} catch (FilesystemException $e) {
			log_message(
				'error',
				'Unable to access stored file {fileId}: {message}',
				[
					'fileId'  => $fileId,
					'message' => $e->getMessage(),
				]
			);

			return $this->response->setStatusCode(503);
		}
	}

	/**
	 * Display an item's thumbnail.
	 */
	public function thumbnail(int $itemId)
	{
		$fileModel       = new ItemFileModel();
		$itemModel       = new ItemModel();
		$collectionModel = new CollectionModel();

		$item = $itemModel
			->where('id', $itemId)
			->where('status', 'published')
			->first();

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$collection = $collectionModel
			->where('id', $item['collection_id'])
			->where('visibility', 'public')
			->first();

		if ($collection === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		// Find the latest preview or thumbnail.
		$thumbnail = $fileModel
			->where('item_id', $itemId)
			->whereIn('kind', ['preview', 'thumbnail'])
			->orderBy('id', 'DESC')
			->first();

		if ($thumbnail === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$allowedMimeTypes = [
			'image/jpeg',
			'image/png',
			'image/webp',
		];

		$mimeType = $thumbnail['mime_type'] ?? '';

		if (! in_array($mimeType, $allowedMimeTypes, true)) {
			throw PageNotFoundException::forPageNotFound();
		}

		try {
			$diskName = ! empty($thumbnail['disk'])
				? $thumbnail['disk']
				: 'local';

			$disk = service('storage')->disk($diskName);
			$path = $thumbnail['path'];

			// Verify that the stored object exists.
			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$cacheControl = 'private, max-age=31536000, immutable';

			// Local storage: let CodeIgniter serve the file directly.
			$localPath = $disk->localPath($path);

			if ($localPath !== null) {
				if (! is_file($localPath) || ! is_readable($localPath)) {
					throw PageNotFoundException::forPageNotFound();
				}

				return $this->response
					->download($localPath, null)
					->setFileName(basename($path))
					->setContentType($mimeType, '')
					->inline()
					->setHeader('X-Content-Type-Options', 'nosniff')
					->setHeader('Cache-Control', $cacheControl);
			}

			// Remote storage: redirect to a temporary URL.
			$url = $disk->temporaryUrl(
				$path,
				new DateTimeImmutable('+5 minutes'),
				[
					'ResponseContentDisposition' => 'inline',
					'ResponseContentType'         => $mimeType,
					'ResponseCacheControl'        => 'private, max-age=240',
				]
			);

			if ($url === null) {
				log_message(
					'error',
					'Unable to generate temporary thumbnail URL for item {itemId}.',
					['itemId' => $itemId]
				);

				return $this->response->setStatusCode(503);
			}

			return redirect()
				->to($url)
				->setHeader('Cache-Control', 'private, max-age=240');

		} catch (FilesystemException $e) {
			log_message(
				'error',
				'Unable to access public thumbnail for item {itemId}: {message}',
				[
					'itemId'  => $itemId,
					'message' => $e->getMessage(),
				]
			);

			throw PageNotFoundException::forPageNotFound();
		}
	}


	/**
	 * Sanitize a filename for download responses.
	 */
	private function sanitizeDownloadFilename(string $filename): string
	{
		$filename = str_replace('\\', '/', $filename);
		$filename = basename($filename);

		$filename = preg_replace(
			'/[\x00-\x1F\x7F]/',
			'',
			$filename
		) ?? '';

		$filename = trim($filename);

		return $filename !== '' ? $filename : 'download';
	}
}
