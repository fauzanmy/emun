<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use CodeIgniter\HTTP\ResponseInterface;

use App\Models\CollectionModel;

class HomeController extends BaseController
{
    public function index()
    {
        $collectionModel    = new CollectionModel();
        
        $collections = $collectionModel
            ->select('collections.*, COUNT(items.id) AS item_count')
            ->join(
                'items',
                'items.collection_id = collections.id
                AND items.status = "published"',
                'left'
            )
            ->where('collections.visibility', 'public')
            ->groupBy('collections.id')
            ->orderBy('collections.name', 'ASC')
            ->findAll();

        return view('emun/home/index', [
            'collections' => $collections,
        ]);
    }
}
