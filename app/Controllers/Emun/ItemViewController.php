<?php

declare(strict_types=1);

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Items\ItemLikeService;
use App\Models\ItemCounterModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Public counters for the item page: counts a view and reports the
 * current view and like counts, and whether this visitor has liked the
 * item (by user when signed in, by IP address for a guest).
 *
 * The item page is cached for guests (and may also be cached by the host),
 * so the counts in its HTML can be minutes old and it cannot count views
 * itself. A small script on the page calls one of these endpoints on
 * every load and shows the fresh numbers:
 * - store():  counts one view (the page sends it once per browser per
 *             day) and returns the counts;
 * - counts(): returns the counts without counting a view.
 *
 * Both:
 * - are POST only, so no browser, proxy or host cache can keep an old
 *   answer (they are also sent with Cache-Control: no-store);
 * - return no data beyond the public counts and this visitor's like state;
 * - answer only for items this visitor may read (same rules as listings);
 * - are throttled per IP address;
 * - start no session for guests and are CSRF-exempt, since cached pages carry no
 *   token; the worst a forged request can do is add a view.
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

		$ip          = (string) $this->request->getIPAddress();
		$throttleKey = $throttlePrefix . md5($ip);

		if (! service('throttler')->check($throttleKey, $rateLimit, MINUTE)) {
			return $this->response->setStatusCode(429);
		}

		$itemModel = new ItemModel();

		$builder = $itemModel
			->select('items.id')
			->join('collections', 'collections.id = items.collection_id')
			->where('items.id', $id);

		$itemModel->scopeVisible($builder);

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
			'liked' => (new ItemLikeService())->hasLiked($id, $this->userId(), $ip),
		]);
	}

	private function userId(): ?int
	{
		$user = emun_user();

		return $user !== null ? (int) $user->id : null;
	}
}
