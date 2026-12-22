<?php

declare(strict_types=1);

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\ItemCounterModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public counters for the item page: counts a view and reports the
 * current view and like counts.
 *
 * The item page is cached for guests (and may also be cached by the host),
 * so the counts in its HTML can be minutes old and it cannot count views
 * itself. A small script on the page calls one of these endpoints on
 * every load and shows the fresh numbers:
 * - store():  POST, counts one view (the page sends it once per browser
 *             per day) and returns the counts;
 * - counts(): GET, returns the counts without counting a view.
 *
 * Both:
 * - return no data beyond the public view and like counts;
 * - answer only for publicly visible items (same rules as listings);
 * - are throttled per IP address;
 * - start no session (store() is CSRF-exempt, since cached pages carry no
 *   token; the worst a forged request can do is add a view, as before);
 * - are never cached (Cache-Control: no-store).
 */
class ItemViewController extends BaseController
{
	/**
	 * Views accepted per IP address per minute.
	 */
	private const RATE_LIMIT = 30;

	/**
	 * Count reads accepted per IP address per minute.
	 */
	private const COUNTS_RATE_LIMIT = 60;

	public function store(int $id): ResponseInterface
	{
		return $this->respond($id, 'itemview_', self::RATE_LIMIT, true);
	}

	public function counts(int $id): ResponseInterface
	{
		return $this->respond($id, 'itemcounts_', self::COUNTS_RATE_LIMIT, false);
	}

	private function respond(int $id, string $throttlePrefix, int $rateLimit, bool $countView): ResponseInterface
	{
		$this->response->setHeader('Cache-Control', 'no-store');

		$throttleKey = $throttlePrefix . md5((string) $this->request->getIPAddress());

		if (! service('throttler')->check($throttleKey, $rateLimit, MINUTE)) {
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

		if ($countView) {
			$counterModel->incrementView($id);
		}

		$counter = $counterModel->find($id);

		return $this->response->setJSON([
			'views' => (int) ($counter['view_count'] ?? 0),
			'likes' => (int) ($counter['like_count'] ?? 0),
		]);
	}
}
