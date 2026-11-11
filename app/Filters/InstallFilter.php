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

		$basePath = $this->getBasePath($request);
		$path = trim($request->getUri()->getPath(), '/');

		// Normalize request path for subdirectory installations.
		if (
			$basePath !== ''
			&& ($path === $basePath || str_starts_with($path, $basePath . '/'))
		) {
			$path = ltrim(substr($path, strlen($basePath)), '/');
		}

		$isSetupRoute = $path === 'setup'
			|| str_starts_with($path, 'setup/');

		if ($installation->isInstalled()) {
			if ($path === 'setup/complete') {
				return null;
			}

			if ($isSetupRoute) {
				return redirect()->to(
					$this->getApplicationBaseURL($request)
				);
			}

			return null;
		}

		if (! $isSetupRoute) {
			return redirect()->to(
				$this->getApplicationBaseURL($request) . 'setup'
			);
		}

		return null;
	}

	/**
	 * Get application base path from the front controller location.
	 */
	private function getBasePath(RequestInterface $request): string
	{
		$scriptName = $request->getServer('SCRIPT_NAME');

		if (! is_string($scriptName) || $scriptName === '') {
			return '';
		}

		$directory = dirname($scriptName);

		if ($directory === '.' || $directory === DIRECTORY_SEPARATOR) {
			return '';
		}

		return trim(str_replace('\\', '/', $directory), '/');
	}

	/**
	 * Build a local application path.
	 */
	private function buildPath(string $basePath, string $path): string
	{
		return '/' . ($basePath !== '' ? $basePath : '')
			. '/' . ltrim($path, '/');
	}

	public function after(
		RequestInterface $request,
		ResponseInterface $response,
		$arguments = null
	) {
		// No post-processing required.
	}

	/**
	 * Get application base URL from the current request.
	 */
	private function getApplicationBaseURL(
		RequestInterface $request
	): string {
		$host = $request->getServer('HTTP_HOST');

		if (! is_string($host) || $host === '') {
			throw new \RuntimeException(
				'Unable to determine application hostname.'
			);
		}

		$https = $request->getServer('HTTPS');

		$scheme = (
			is_string($https)
			&& $https !== ''
			&& strtolower($https) !== 'off'
		) ? 'https' : 'http';

		$scriptName = $request->getServer('SCRIPT_NAME');
		$directory = is_string($scriptName)
			? dirname($scriptName)
			: '';

		$basePath = (
			$directory === '.'
			|| $directory === DIRECTORY_SEPARATOR
		)
			? ''
			: '/' . trim(str_replace('\\', '/', $directory), '/');

		return $scheme . '://' . $host . $basePath . '/';
	}
}