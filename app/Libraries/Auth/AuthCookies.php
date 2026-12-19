<?php

declare(strict_types=1);

namespace App\Libraries\Auth;

use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;

/**
 * Tells, without starting a session, whether a request can belong to a
 * signed-in user.
 *
 * Shield's session authenticator needs either the session cookie or the
 * remember-me cookie. A request that carries neither, and runs with no
 * session already started, is certainly a guest. Any other request still
 * goes through the full Shield check: this class never grants anything.
 */
final class AuthCookies
{
	public static function mayBeSignedIn(?RequestInterface $request = null): bool
	{
		// A session already started (by a login, a test or any other code)
		// must be checked by Shield.
		if (isset($_SESSION)) {
			return true;
		}

		$request ??= service('request');

		if (! $request instanceof IncomingRequest) {
			return true;
		}

		$prefix = (string) config('Cookie')->prefix;

		foreach (self::cookieNames() as $name) {
			if ($request->getCookie($name) !== null || $request->getCookie($prefix . $name) !== null) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string>
	 */
	private static function cookieNames(): array
	{
		$names = [(string) config('Session')->cookieName];

		$remember = config('Auth')->sessionConfig['rememberCookieName'] ?? 'remember';

		if (is_string($remember) && $remember !== '') {
			$names[] = $remember;
		}

		return $names;
	}
}
