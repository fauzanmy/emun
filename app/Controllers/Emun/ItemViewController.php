<?php

declare(strict_types=1);

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\ItemCounterModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Counts one item view, sent by a small beacon on the item page.
 *
 * The item page is cached for guests, so it cannot count views itself.
 * This endpoint:
 * - accepts POST only and returns no data beyond the public view count;
 * - counts only items that are publicly visible (same rules as listings);
 * - is throttled per IP address;
 * - starts no session (CSRF-exempt, since cached pages carry no token;
 *   the worst a forged request can do is add a view, as before).
 *
 * The page de-duplicates repeat views per browser for one day.
 */
class ItemViewController extends BaseController
{
	/**
	 * Views accepted per IP address per minute.
	 */
	private const RATE_LIMIT = 30;

	public function store(int $id): ResponseInterface
	{
		$this->response->setHeader('Cache-Control', 'no-store');

		$throttleKey = 'itemview_' . md5((string) $this->request->getIPAddress());

		if (! service('throttler')->check($throttleKey, self::RATE_LIMIT, MINUTE)) {
			return $this->response->setStatusCode(429);
		}

		$itemModel = new ItemModel();

		$builder = $itemModel
			->select('items.id')
			->join('collections', 'collections.id = items.collection_id')
			->where('items.id', $id);

		$itemModel->scopePublic($builder);

		if ($builder->first() === null) {
			return $this->response->setStatusCode(404);
		}

		$counterModel = new ItemCounterModel();
		$counterModel->incrementView($id);

		$counter = $counterModel->find($id);

		return $this->response->setJSON([
			'views' => (int) ($counter['view_count'] ?? 0),
		]);
	}
}
