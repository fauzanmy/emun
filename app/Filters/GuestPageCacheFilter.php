<?php

declare(strict_types=1);

namespace App\Filters;

use App\Libraries\Cache\GuestPageCache;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Replaces the framework "pagecache" filter: serves and stores pages
 * for guests only. See GuestPageCache for the safety rules.
 */
class GuestPageCacheFilter implements FilterInterface
{
	public function before(RequestInterface $request, $arguments = null)
	{
		return GuestPageCache::fetch($request, service('response'));
	}

	public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
	{
		GuestPageCache::store($request, $response);

		return $response;
	}
}
