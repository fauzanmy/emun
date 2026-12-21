<?php

declare(strict_types=1);

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Items\ItemLikeService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Likes and unlikes an item from the public item page.
 *
 * - Signed-in users are recorded once per item (they can unlike later).
 * - Guests only move the like counter; the page remembers their choice
 *   in the browser.
 *
 * Like the view beacon, these endpoints are sent from pages that may be
 * cached for guests, so they carry no CSRF token. Instead they:
 * - accept POST only, with an `X-Requested-With: XMLHttpRequest` header
 *   (a cross-site form cannot send it, and a cross-site fetch with it needs
 *   a CORS preflight that Emun does not allow);
 * - rely on the SameSite=Lax session cookie, so a cross-site request is
 *   never treated as a signed-in user;
 * - are throttled per IP address;
 * - only accept publicly visible items;
 * - start no session for guests.
 */
class ItemLikeController extends BaseController
{
	/**
	 * Like and unlike requests accepted per IP address per minute.
	 */
	private const RATE_LIMIT = 20;

	public function like(int $id): ResponseInterface
	{
		return $this->handle($id, true);
	}

	public function unlike(int $id): ResponseInterface
	{
		return $this->handle($id, false);
	}

	private function handle(int $id, bool $like): ResponseInterface
	{
		$this->response->setHeader('Cache-Control', 'no-store');

		if (! $this->request->isAJAX()) {
			return $this->response->setStatusCode(400);
		}

		$throttleKey = 'itemlike_' . md5((string) $this->request->getIPAddress());

		if (! service('throttler')->check($throttleKey, self::RATE_LIMIT, MINUTE)) {
			return $this->response->setStatusCode(429);
		}

		$likes = new ItemLikeService();

		if (! $likes->isLikeable($id)) {
			return $this->response->setStatusCode(404);
		}

		$user   = emun_user();
		$userId = $user !== null ? (int) $user->id : null;

		if ($like) {
			$likes->like($id, $userId);
		} else {
			$likes->unlike($id, $userId);
		}

		return $this->response->setJSON([
			'likes' => $likes->count($id),
			'liked' => $like,
		]);
	}
}
