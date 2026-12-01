<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\FileAccessService;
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
	 * Download a publicly accessible original or attachment file.
	 */
	public function download(int $fileId)
	{
		$fileModel = new ItemFileModel();
		$itemModel = new ItemModel();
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

		$decision = (new FileAccessService())->decidePublic(
			$file,
			$item,
			$collection
		);

		if ($decision === FileAccessService::LOGIN_REQUIRED) {
			// Shield returns the user here after a successful login.
			session()->setTempdata('beforeLoginUrl', current_url(), 300);

			return redirect()
				->to(url_to('login'))
				->with('error', 'Please log in to download this file.');
		}

		if ($decision !== FileAccessService::ALLOW) {
			return $this->response
				->setStatusCode(403)
				->setBody('You do not have permission to download this file.');
		}

		$noStore = ($file['access'] ?? FileAccessService::ACCESS_PUBLIC)
			!== FileAccessService::ACCESS_PUBLIC;

		try {
			$diskName = ! empty($file['disk'])
				? $file['disk']
				: 'local';

			$disk = service('storage')->disk($diskName);
			$path = $file['path'];

			if (! $disk->exists($path)) {
				throw PageNotFoundException::forPageNotFound();
			}

			$filename = $this->sanitizeDownloadFilename(
				$file['original_name'] ?? 'download'
			);

			$localPath = $disk->localPath($path);

			// Local storage.
			if ($localPath !== null) {
				if (! is_file($localPath) || ! is_readable($localPath)) {
					throw PageNotFoundException::forPageNotFound();
				}

				(new ItemCounterModel())->incrementDownload(
					(int) $item['id']
				);

				$response = $this->response
					->download($localPath, null)
					->setFileName($filename)
					->setHeader('X-Content-Type-Options', 'nosniff');

				if ($noStore) {
					$response->setHeader('Cache-Control', 'private, no-store');
				}

				return $response;
			}

			// Remote storage.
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

			(new ItemCounterModel())->incrementDownload(
				(int) $item['id']
			);

			$redirect = redirect()->to($url);

			if ($noStore) {
				$redirect->setHeader('Cache-Control', 'private, no-store');
			}

			return $redirect;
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