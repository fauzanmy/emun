<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;
use App\Models\ItemModel;
use App\Models\ItemCounterModel;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;

class ItemController extends BaseController
{
    public function show(string $ulid): string
    {
        $itemModel = new ItemModel();
        $item      = $itemModel->findByUlid($ulid);

        if ($item === null || $item['status'] !== 'published') {
            throw new \CodeIgniter\Exceptions\PageNotFoundException();
        }

        // Cek akses koleksi
        $collectionModel = new CollectionModel();
        $collection      = $collectionModel->find($item['collection_id']);

        if ($collection['visibility'] === 'private' && ! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        // Increment view
        $counterModel = new ItemCounterModel();
        $counterModel->increment($item['id'], 'view_count');

        $fileModel = new ItemFileModel();

        return view('items/show', [
            'item'       => $item,
            'collection' => $collection,
            'files'      => $fileModel->getByItem($item['id']),
            'primary'    => $fileModel->getPrimaryFile($item['id']),
        ]);
    }

    public function download(string $ulid): \CodeIgniter\HTTP\Response
    {
        $itemModel = new ItemModel();
        $item      = $itemModel->findByUlid($ulid);

        if ($item === null || $item['status'] !== 'published') {
            throw new \CodeIgniter\Exceptions\PageNotFoundException();
        }

        // Cek akses koleksi
        $collectionModel = new CollectionModel();
        $collection      = $collectionModel->find($item['collection_id']);

        if ($collection['visibility'] === 'private' && ! auth()->loggedIn()) {
            return redirect()->to('/login');
        }

        $fileModel = new ItemFileModel();
        $file      = $fileModel->getPrimaryFile($item['id']);

        if ($file === null) {
            throw new \CodeIgniter\Exceptions\PageNotFoundException();
        }

        // Increment download
        $counterModel = new ItemCounterModel();
        $counterModel->increment($item['id'], 'download_count');

        $path = WRITEPATH . 'uploads/' . $file['path'];

        return $this->response
            ->setHeader('Content-Type', $file['mime_type'])
            ->setHeader('Content-Disposition', 'attachment; filename="' . $file['original_name'] . '"')
            ->setBody(file_get_contents($path));
    }
}
