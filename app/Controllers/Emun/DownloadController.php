<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;

use CodeIgniter\Exceptions\PageNotFoundException;

class DownloadController extends BaseController
{
	public function download(int $fileId)
	{
		$fileModel     = new ItemFileModel();
		$itemModel     = new ItemModel();
		$collectionModel = new CollectionModel();

		$file = $fileModel->find($fileId);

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

		return $this->response->download($absolutePath, null)
			->setFileName($file['original_name']);
	}
}
