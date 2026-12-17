<?php

declare(strict_types=1);

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Libraries\Thumbnails\ThumbnailAccessService;
use App\Libraries\Thumbnails\ThumbnailService;
use App\Libraries\Thumbnails\ThumbnailUrlResolver;
use App\Models\ItemFileModel;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use Throwable;

/**
 * Delivers thumbnails that have no direct public URL.
 *
 * Used for authenticated and private assets, and for public assets whose
 * disk exposes no public URL. Permission is checked before anything is
 * read. A visitor who may not see an asset gets the same 404 as for an
 * asset that does not exist.
 */
class MediaDeliveryController extends BaseController
{
	private const MIME_TYPES = [
		'webp' => 'image/webp',
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
	];

	public function show(int $id, string $variant): ResponseInterface
	{
		$row = (new ItemFileModel())
			->where('id', $id)
			->where('kind', ThumbnailService::KIND)
			->first();

		if ($row === null) {
			return $this->notFound();
		}

		$access = new ThumbnailAccessService();

		if ($access->decide($row, auth()->user()) !== ThumbnailAccessService::ALLOW) {
			return $this->notFound();
		}

		$path = (new ThumbnailUrlResolver())->variantPath($row, $variant);

		if ($path === null || ! ThumbnailService::isThumbnailPath($path)) {
			return $this->notFound();
		}

		$cacheControl = $access->cacheControl($row);

		try {
			$disk      = service('storage')->disk();
			$localPath = $disk->localPath($path);

			if ($localPath !== null) {
				return $this->withCacheControl(
					$this->response->download($localPath, null)->inline(),
					$cacheControl
				)->setHeader('X-Content-Type-Options', 'nosniff');
			}

			if (! $disk->exists($path)) {
				return $this->notFound();
			}

			$url = $disk->temporaryUrl($path, new DateTimeImmutable('+5 minutes'));

			if ($url !== null) {
				// The signed URL expires: the redirect itself is never cached.
				return $this->withCacheControl(redirect()->to($url), 'private, no-store');
			}

			$stream = $disk->readStream($path);
			$body   = stream_get_contents($stream);
			fclose($stream);

			if ($body === false) {
				return $this->notFound();
			}

			return $this->withCacheControl(
				$this->response->setContentType($this->mimeType($path)),
				$cacheControl
			)
				->setHeader('X-Content-Type-Options', 'nosniff')
				->setBody($body);
		} catch (Throwable $e) {
			log_message('error', 'Unable to deliver thumbnail {id}: {message}', [
				'id'      => $id,
				'message' => $e->getMessage(),
			]);

			return $this->notFound();
		}
	}

	private function notFound(): ResponseInterface
	{
		return $this->withCacheControl($this->response->setStatusCode(404), 'private, no-store')
			->setBody('Not found');
	}

	/**
	 * Replace, not append: the framework already sets Cache-Control on
	 * downloads and as a default, and a merged value would contradict ours.
	 */
	private function withCacheControl(ResponseInterface $response, string $value): ResponseInterface
	{
		return $response
			->removeHeader('Cache-Control')
			->setHeader('Cache-Control', $value);
	}

	private function mimeType(string $path): string
	{
		return self::MIME_TYPES[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
	}
}
