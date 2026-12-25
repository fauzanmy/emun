<?php

namespace App\Controllers\Emun;

use App\Controllers\BaseController;
use App\Models\CollectionModel;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;
use DateTimeImmutable;
use DateTimeZone;

class SitemapController extends BaseController
{
	private const CACHE_TTL = 900;
	private const ITEMS_PER_SITEMAP = 2000;
	private const MAX_TAG_URLS = 5000;

	protected CollectionModel $collectionModel;
	protected ItemModel $itemModel;

	public function __construct()
	{
		$this->collectionModel = new CollectionModel();
		$this->itemModel = new ItemModel();
	}

	/**
	 * Sitemap index.
	 *
	 * /sitemap.xml
	 */
	public function index(): ResponseInterface
	{
		$cache = cache();
		$xml = $cache->get('sitemap_index');

		if ($xml === null) {
			$itemPages = $this->getItemPageCount();

			$sitemaps = [
				site_url('sitemap-pages.xml'),
				site_url('sitemap-collections.xml'),
				site_url('sitemap-tags.xml'),
			];

			for ($page = 1; $page <= $itemPages; $page++) {
				$sitemaps[] = site_url('sitemap-items-' . $page . '.xml');
			}

			$xml = $this->renderSitemapIndex($sitemaps);

			$cache->save('sitemap_index', $xml, self::CACHE_TTL);
		}

		return $this->xmlResponse($xml);
	}

	/**
	 * Static pages sitemap.
	 *
	 * /sitemap-pages.xml
	 */
	public function pages(): ResponseInterface
	{
		$xml = $this->cached('sitemap_pages', function (): string {
			return $this->renderUrlSet([
				[
					'loc' => site_url('/'),
					'lastmod' => null,
				],
			]);
		});

		return $this->xmlResponse($xml);
	}

	/**
	 * Public collections sitemap.
	 *
	 * /sitemap-collections.xml
	 */
	public function collections(): ResponseInterface
	{
		$xml = $this->cached('sitemap_collections', function (): string {
			$collections = $this->collectionModel
				->select('slug, updated_at')
				->where('visibility', 'public')
				->where('deleted_at', null)
				->orderBy('id', 'ASC')
				->findAll();

			$urls = [];

			foreach ($collections as $collection) {
				$urls[] = [
					'loc' => site_url('collections/' . $collection['slug']),
					'lastmod' => $collection['updated_at'] ?? null,
				];
			}

			return $this->renderUrlSet($urls);
		});

		return $this->xmlResponse($xml);
	}

	/**
	 * Public tags sitemap.
	 *
	 * Only tags that have at least one publicly accessible item are listed,
	 * so empty tag pages are not submitted to search engines.
	 *
	 * /sitemap-tags.xml
	 */
	public function tags(): ResponseInterface
	{
		$xml = $this->cached('sitemap_tags', function (): string {
			$tags = db_connect()
				->table('tags')
				->select('tags.slug, MAX(items.updated_at) AS updated_at')
				->join('item_tags', 'item_tags.tag_id = tags.id')
				->join('items', 'items.id = item_tags.item_id')
				->join('collections', 'collections.id = items.collection_id')
				->where('items.status', 'published')
				->where('items.deleted_at', null)
				->where('collections.deleted_at', null)
				->where('collections.visibility', 'public')
				->groupBy('tags.id, tags.slug')
				->orderBy('tags.id', 'ASC')
				->limit(self::MAX_TAG_URLS)
				->get()
				->getResultArray();

			$urls = [];

			foreach ($tags as $tag) {
				$urls[] = [
					'loc'     => site_url('tags/' . $tag['slug']),
					'lastmod' => $tag['updated_at'] ?? null,
				];
			}

			return $this->renderUrlSet($urls);
		});

		return $this->xmlResponse($xml);
	}

	/**
	 * Public items sitemap.
	 *
	 * /sitemap-items-1.xml
	 * /sitemap-items-2.xml
	 * ...
	 */
	public function items(int $page = 1): ResponseInterface
	{
		$key = 'sitemap_items_' . $page;

		if ($page < 1 || (cache()->get($key) === null && $page > $this->getItemPageCount())) {
			return $this->response->setStatusCode(404);
		}

		$xml = $this->cached($key, function () use ($page): string {
			$offset = ($page - 1) * self::ITEMS_PER_SITEMAP;

			$items = $this->itemModel
				->select('items.slug, items.updated_at')
				->join('collections', 'collections.id = items.collection_id')
				->where('items.status', 'published')
				->where('items.deleted_at', null)
				->where('collections.deleted_at', null)
				->where('collections.visibility', 'public')
				->orderBy('items.id', 'ASC')
				->findAll(self::ITEMS_PER_SITEMAP, $offset);

			$urls = [];

			foreach ($items as $item) {
				$urls[] = [
					'loc' => site_url('items/' . $item['slug']),
					'lastmod' => $item['updated_at'] ?? null,
				];
			}

			return $this->renderUrlSet($urls);
		});

		return $this->xmlResponse($xml);
	}

	/**
	 * Number of item sitemaps, at least one.
	 */
	private function getItemPageCount(): int
	{
		return max(1, (int) ceil($this->getPublicItemCount() / self::ITEMS_PER_SITEMAP));
	}

	/**
	 * Count all publicly accessible items.
	 */
	private function getPublicItemCount(): int
	{
		return db_connect()
			->table('items')
			->join('collections', 'collections.id = items.collection_id')
			->where('items.status', 'published')
			->where('items.deleted_at', null)
			->where('collections.deleted_at', null)
			->where('collections.visibility', 'public')
			->countAllResults();
	}

	/**
	 * Cache wrapper.
	 */
	private function cached(string $key, callable $callback): string
	{
		$cache = cache();
		$xml = $cache->get($key);

		if ($xml === null) {
			$xml = $callback();
			$cache->save($key, $xml, self::CACHE_TTL);
		}

		return $xml;
	}

	/**
	 * Render sitemap index XML.
	 */
	private function renderSitemapIndex(array $sitemaps): string
	{
		$xml = '<?xml version="1.0" encoding="UTF-8"?>';
		$xml .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

		foreach ($sitemaps as $sitemap) {
			$xml .= '<sitemap>';
			$xml .= '<loc>' . $this->xmlEscape($sitemap) . '</loc>';
			$xml .= '</sitemap>';
		}

		$xml .= '</sitemapindex>';

		return $xml;
	}

	/**
	 * Render URL set XML.
	 */
	private function renderUrlSet(array $urls): string
	{
		$xml = '<?xml version="1.0" encoding="UTF-8"?>';
		$xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';

		foreach ($urls as $url) {
			$xml .= '<url>';
			$xml .= '<loc>' . $this->xmlEscape($url['loc']) . '</loc>';

			$lastmod = $this->formatLastmod($url['lastmod'] ?? null);

			if ($lastmod !== null) {
				$xml .= '<lastmod>' . $this->xmlEscape($lastmod) . '</lastmod>';
			}

			$xml .= '</url>';
		}

		$xml .= '</urlset>';

		return $xml;
	}

	/**
	 * Format lastmod as ISO 8601 UTC.
	 */
	private function formatLastmod(?string $date): ?string
	{
		if (empty($date)) {
			return null;
		}

		try {
			return (new DateTimeImmutable($date))
				->setTimezone(new DateTimeZone('UTC'))
				->format('Y-m-d\TH:i:sP');
		} catch (\Throwable $e) {
			return null;
		}
	}

	/**
	 * Escape XML values.
	 */
	private function xmlEscape(string $value): string
	{
		return htmlspecialchars(
			$value,
			ENT_XML1 | ENT_QUOTES,
			'UTF-8'
		);
	}

	/**
	 * Return XML response.
	 */
	private function xmlResponse(string $xml): ResponseInterface
	{
		return $this->response
			->setContentType('application/xml', 'UTF-8')
			->setBody($xml);
	}
}