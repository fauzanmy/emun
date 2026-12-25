<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Files\FileAccessService;
use App\Libraries\Files\StoredFileResponder;
use App\Models\CollectionModel;
use App\Models\ItemCounterModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class DownloadController extends BaseController
{
	/**
	 * Downloads of one file counted per IP address per hour. Further
	 * downloads are still sent, only not counted. The limit leaves room
	 * for several readers behind one address, such as a campus network.
	 */
	private const COUNT_LIMIT = 10;

	/**
	 * Download a publicly accessible original or attachment file.
	 */
	public function download(int $fileId)
	{
		$file = (new ItemFileModel())
			->where('id', $fileId)
			->whereIn('kind', ItemFileModel::PUBLIC_KINDS)
			->first();

		if ($file === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$item = (new ItemModel())
			->where('id', $file['item_id'])
			->where('status', 'published')
			->first();

		return $this->deliver($file, $item, false);
	}

	/**
	 * Show a PDF of an Item inline, under the Item's own path
	 * (/items/{slug}/files/{fileId}/{name}.pdf).
	 *
	 * Google Scholar wants the full text in the same subdirectory as the
	 * abstract page; this is the URL printed as citation_pdf_url. The
	 * access checks are those of download(). The file name in the URL is
	 * only cosmetic.
	 */
	public function itemPdf(string $slug, int $fileId)
	{
		$item = (new ItemModel())
			->where('slug', $slug)
			->where('status', 'published')
			->first();

		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		// The file must belong to this Item and be a PDF.
		$file = (new ItemFileModel())
			->where('id', $fileId)
			->where('item_id', $item['id'])
			->whereIn('kind', ItemFileModel::PUBLIC_KINDS)
			->first();

		if ($file === null || strtolower((string) $file['mime_type']) !== 'application/pdf') {
			throw PageNotFoundException::forPageNotFound();
		}

		return $this->deliver($file, $item, true);
	}

	/**
	 * Check the Item, its collection and the file's access, then send it.
	 *
	 * @param array<string, mixed>      $file
	 * @param array<string, mixed>|null $item
	 */
	private function deliver(array $file, ?array $item, bool $inline)
	{
		if ($item === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$collection = (new CollectionModel())
			->where('id', $item['collection_id'])
			->whereReadable()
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

		$responder = new StoredFileResponder();

		$response = $inline
			? $responder->view($file, $this->response)
			: $responder->download($file, $this->response, 'download');

		// Only a file that is actually sent or redirected to counts.
		if ($response->getStatusCode() >= 400) {
			return $response;
		}

		if ($this->shouldCount((int) $file['id'])) {
			(new ItemCounterModel())->incrementDownload((int) $item['id']);
		}

		// A file that is not open to everyone must not stay in a shared or browser cache.
		if (
			($file['access'] ?? FileAccessService::ACCESS_PUBLIC) !== FileAccessService::ACCESS_PUBLIC
			|| $collection['visibility'] !== 'public'
		) {
			$response->removeHeader('Cache-Control');
			$response->setHeader('Cache-Control', 'private, no-store');
		}

		return $response;
	}

	/**
	 * Keeps repeated requests from inflating the download counter.
	 */
	private function shouldCount(int $fileId): bool
	{
		$key = 'download_' . $fileId . '_' . md5((string) $this->request->getIPAddress());

		return service('throttler')->check($key, self::COUNT_LIMIT, HOUR);
	}
}
