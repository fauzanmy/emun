<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\ItemCounterModel;

use CodeIgniter\Exceptions\PageNotFoundException;

class DownloadController extends BaseController
{
	public function download(int $fileId)
	{
		$fileModel     = new ItemFileModel();
		$itemModel     = new ItemModel();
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

		$absolutePath = WRITEPATH . 'uploads/' . $file['path'];

		if (!is_file($absolutePath)) {
			throw PageNotFoundException::forPageNotFound();
		}

		// Increment download counter.
		$counterModel = new ItemCounterModel();

		$counterModel->incrementDownload(
			(int) $item['id']
		);

		return $this->response->download($absolutePath, null)
			->setFileName($file['original_name']);

		return $this->response->download($absolutePath, null)
			->setFileName($file['original_name']);
	}

	/**
	 * Display an item's thumbnail.
	 */
	public function thumbnail(int $itemId)
	{
		$fileModel = new ItemFileModel();
		$itemModel = new ItemModel();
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

		// Serve the most recently registered preview or thumbnail.
		// This keeps the displayed image consistent with the latest upload.
		$thumbnail = $fileModel
			->where('item_id', $itemId)
			->whereIn('kind', ['preview', 'thumbnail'])
			->orderBy('id', 'DESC')
			->first();

		if ($thumbnail === null) {
			$thumbnail = $fileModel
				->where('item_id', $itemId)
				->where('kind', 'thumbnail')
				->orderBy('id', 'DESC')
				->first();
		}

		if ($thumbnail === null) {
			throw PageNotFoundException::forPageNotFound();
		}

		$absolutePath = WRITEPATH . 'uploads/' . $thumbnail['path'];

		if (! is_file($absolutePath) || ! is_readable($absolutePath)) {
			throw PageNotFoundException::forPageNotFound();
		}

		$image = file_get_contents($absolutePath);

		if ($image === false) {
			throw PageNotFoundException::forPageNotFound();
		}

		return $this->response
			->setHeader('Content-Type', $thumbnail['mime_type'])
			->setHeader('X-Content-Type-Options', 'nosniff')
			->setHeader('Cache-Control', 'private, no-store')
			->setBody($image);
	}
}
