<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Cache\GuestPageCache;
use App\Libraries\Files\FileAccessService;
use App\Libraries\Items\RelatedItemsFinder;
use App\Libraries\Metadata\CitationResolver;
use App\Models\CollectionModel;
use App\Models\ItemFileModel;
use App\Models\ItemModel;
use App\Models\ItemCounterModel;
use CodeIgniter\Exceptions\PageNotFoundException;

class ItemController extends BaseController
{
	public function show(string $identifier)
	{
		$itemModel = new ItemModel();
		$collectionModel = new CollectionModel();
		$fileModel = new ItemFileModel();

		// Lookup by slug first.
		$item = $itemModel
			->where('slug', $identifier)
			->where('status', 'published')
			->first();

		$foundByUlid = false;

		// Fallback to ULID.
		if ($item === null) {
			$item = $itemModel
				->where('ulid', $identifier)
				->where('status', 'published')
				->first();

			$foundByUlid = $item !== null;
		}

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

		// Canonical redirect (ULID, or a slug the database matched loosely, such as another letter case).
		if ($foundByUlid || $item['slug'] !== $identifier) {
			return redirect()->route(
				'emun.items.show',
				[$item['slug']]
			)->setStatusCode(301);
		}

		// Public thumbnail only; private and authenticated ones are never shown here.
		$thumbnail = $fileModel->findPublicThumbnail(
			(int) $item['id']
		);

		// Original and attachment remain PHP-delivered downloads.
		$files = $fileModel
			->where('item_id', $item['id'])
			->whereIn('kind', ItemFileModel::PUBLIC_KINDS)
			->orderBy('id', 'ASC')
			->findAll();

		// Per-file state for themes: allow | login | deny.
		$access = new FileAccessService();

		foreach ($files as &$publicFile) {
			$publicFile['access_state'] = $access->decidePublic(
				$publicFile,
				$item,
				$collection
			);
		}

		unset($publicFile);

		// Views are counted by the page's beacon (ItemViewController),
		// so the page itself stays cacheable and session-free.
		$counter = (new ItemCounterModel())->find((int) $item['id']);

		// Load tags only after public item and collection access checks.
		$tags = service('tags')->getItemTags((int) $item['id']);

		// Reuse the loaded tags: no extra query for the tag IDs.
		$relatedItems = (new RelatedItemsFinder())->find(
			$item,
			array_map('intval', array_column($tags, 'id')),
			config('Emun')->relatedItemsLimit
		);

		helper(['theme', 'site']);

		$seo = site_item_og($item, $thumbnail);

		// Citation meta tags, only for schemas with "citation": true.
		$schema = service('metadata')->getSchema((string) ($item['metadata_schema'] ?? ''), true);

		if (($schema['citation'] ?? false) === true) {
			$pdf = CitationResolver::pdfFile($files);

			$seo['citation'] = (new CitationResolver())->resolve(
				$schema,
				(string) $item['title'],
				service('metadata')->decode($item['metadata'] ?? null),
				$pdf === null ? null : url_to(
					'emun.items.pdf',
					$item['slug'],
					(int) $pdf['id'],
					CitationResolver::pdfFileName($pdf)
				)
			);
		}

		GuestPageCache::allow();

		return view(theme_view('page'), [
			'pageTitle'  => $item['title'],
			'seo'        => $seo,
			'item'       => $item,
			'collection' => $collection,
			'thumbnail'  => $thumbnail,
			'files'      => $files,
			'counter'    => $counter,
			'tags'         => $tags,
			'relatedItems' => $relatedItems,
		]);
	}
}