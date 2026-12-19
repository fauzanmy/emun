<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\CSRF;
use CodeIgniter\HTTP\RequestInterface;

/**
 * CSRF filter that leaves safe requests (GET, HEAD, OPTIONS) alone.
 *
 * The framework filter only verifies POST, PUT, PATCH and DELETE, but it
 * builds the Security service on every request. With session-based CSRF
 * that starts a session for every visitor, which sends a cookie and makes
 * public pages uncacheable. Skipping safe methods keeps the exact same
 * protection for every state-changing request.
 */
class CsrfFilter extends CSRF
{
	private const PROTECTED_METHODS = ['POST', 'PUT', 'PATCH', 'DELETE'];

	public function before(RequestInterface $request, $arguments = null)
	{
		if (! in_array(strtoupper($request->getMethod()), self::PROTECTED_METHODS, true)) {
			return null;
		}

		return parent::before($request, $arguments);
	}
}
