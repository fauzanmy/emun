<?php

namespace App\Filters;

use App\Services\InstallationService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

class InstallFilter implements FilterInterface
{
	public function before(RequestInterface $request, $arguments = null)
	{
		$installation = new InstallationService();

		$path = trim($request->getUri()->getPath(), '/');

		// Normalize path for subdirectory installations.
		$basePath = trim(
			(string) parse_url(config('App')->baseURL, PHP_URL_PATH),
			'/'
		);

		if (
			$basePath !== ''
			&& ($path === $basePath || str_starts_with($path, $basePath . '/'))
		) {
			$path = ltrim(substr($path, strlen($basePath)), '/');
		}

		$isSetupRoute = $path === 'setup'
			|| str_starts_with($path, 'setup/');

		if ($installation->isInstalled()) {
			// Allow the completion page after installation.
			if ($path === 'setup/complete') {
				return null;
			}

			if ($isSetupRoute) {
				return redirect()->to(site_url('/'));
			}

			return null;
		}

		if (! $isSetupRoute) {
			return redirect()->to(site_url('setup'));
		}

		return null;
	}

	public function after(
		RequestInterface $request,
		ResponseInterface $response,
		$arguments = null
	) {
		// No post-processing required.
	}
}