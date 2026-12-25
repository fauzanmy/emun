<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Cache\GuestPageCache;
use App\Models\ItemModel;
use App\Models\ItemFileModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class TagController extends BaseController
{
    /**
     * Display published items associated with a public tag.
     */
    public function show(string $slug): string
    {
        $tag = service('tags')->getTagBySlug($slug);

        if ($tag === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $itemModel = new ItemModel();

        $builder = $itemModel
            ->select('items.*')
            ->join(
                'item_tags',
                'item_tags.item_id = items.id',
                'inner'
            )
            ->join(
                'collections',
                'collections.id = items.collection_id',
                'inner'
            )
            ->where('item_tags.tag_id', (int) $tag['id']);

        // Single source of truth for frontend visibility (published item,
        // readable and not deleted collection).
        $itemModel->scopeVisible($builder);

        $items = $builder
            ->orderBy('items.created_at', 'DESC')
            ->orderBy('items.title', 'ASC')
            ->paginate(config('Emun')->publicItemsPerPage);

        // A tag without publicly accessible items (or an out-of-range page)
        // is not a public page.
        if ($items === []) {
            throw PageNotFoundException::forPageNotFound();
        }

        $thumbnails = (new ItemFileModel())->findPublicThumbnails(
            array_column($items, 'id')
        );

        foreach ($items as &$item) {
            $item['thumbnail'] = $thumbnails[(int) $item['id']] ?? null;
        }

        unset($item);

        helper('theme');

        if ($tag['slug'] === $slug) {
            GuestPageCache::allow(null, $itemModel->pager->getPageCount());
        }

        return view(theme_view('tag'), [
            'pageTitle' => $tag['name'],
            'tag'       => $tag,
            'items'     => $items,
            'pager'     => $itemModel->pager,
        ]);
    }
}
