<?php

declare(strict_types=1);

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Blocks public registration (GET and POST) when it is switched off in
 * Site Settings. Dashboard user creation does not go through Shield's
 * register routes, so it is not affected.
 */
class RegistrationFilter implements FilterInterface
{
	public function before(RequestInterface $request, $arguments = null)
	{
		if ((bool) setting('Site.enableRegistration')) {
			return null;
		}

		return redirect()
			->route('login')
			->with('error', 'Registration is currently closed.');
	}

	public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
	{
		return null;
	}
}