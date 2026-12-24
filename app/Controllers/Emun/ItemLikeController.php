<?php

declare(strict_types=1);

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Items\ItemLikeService;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Likes an item from the public item page: one like per signed-in user,
 * or per IP address for guests (see ItemLikeService).
 *
 * Like the view beacon, this endpoint is sent from pages that may be
 * cached for guests, so it carries no CSRF token. Instead it:
 * - accepts POST only, with an `X-Requested-With: XMLHttpRequest` header
 *   (a cross-site form cannot send it, and a cross-site fetch with it needs
 *   a CORS preflight that Emun does not allow);
 * - relies on the SameSite=Lax session cookie, so a cross-site request is
 *   never treated as a signed-in user;
 * - is throttled per IP address;
 * - only accepts publicly visible items;
 * - starts no session for guests;
 * - is never cached (Cache-Control: no-store).
 */
class ItemLikeController extends BaseController
{
	/**
	 * Like requests accepted per IP address per minute.
	 */
	private const RATE_LIMIT = 20;

	public function like(int $id): ResponseInterface
	{
		$this->response->setHeader('Cache-Control', 'no-store');

		if (! $this->request->isAJAX()) {
			return $this->response->setStatusCode(400);
		}

		$ip = (string) $this->request->getIPAddress();

		if (! service('throttler')->check('itemlike_' . md5($ip), self::RATE_LIMIT, MINUTE)) {
			return $this->response->setStatusCode(429);
		}

		$likes = new ItemLikeService();

		if (! $likes->isLikeable($id)) {
			return $this->response->setStatusCode(404);
		}

		$user = emun_user();

		$likes->like(
			$id,
			$user !== null ? (int) $user->id : null,
			$ip,
			$this->request->getUserAgent()->getAgentString()
		);

		return $this->response->setJSON([
			'likes' => $likes->count($id),
			'liked' => true,
		]);
	}
}
