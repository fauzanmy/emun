<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\ItemModel;

class SearchController extends BaseController
{
    public function index()
    {
        $keyword = trim((string) $this->request->getGet('q'));

        $itemModel = new ItemModel();

        $builder = $itemModel
            ->select([
                'items.id',
                'items.ulid',
                'items.slug',
                'items.title',
                'items.creator',
                'items.metadata',
                'items.created_at',
                'collections.name as collection_name',
                'collections.slug as collection_slug',
            ])
            ->join('collections', 'collections.id = items.collection_id')
            ->where('items.status', 'published');

        if ($keyword !== '') {
            $builder
                ->groupStart()
                    ->like('items.title', $keyword)
                    ->orLike('items.creator', $keyword)
                    ->orLike('collections.name', $keyword)
                    ->orLike('items.metadata', $keyword)
                ->groupEnd();
        }

        $items = $builder
            ->orderBy('items.created_at', 'DESC')
            ->paginate(12);

        return view('emun/search/index', [
            'keyword' => $keyword,
            'items'    => $items,
            'pager'    => $itemModel->pager,
        ]);
    }
}