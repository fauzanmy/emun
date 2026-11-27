<?php

declare(strict_types=1);

namespace App\\Controllers\\Emun;

use App\\Controllers\\BaseController;
use CodeIgniter\\HTTP\\ResponseInterface;

class SitemapController extends BaseController
{
    private const URLS_PER_SITEMAP = 2000;
    private const CACHE_TTL = 900;

    public function index(): ResponseInterface
    {
        $cache = cache();
        $xml = $cache->get('sitemap:index');

        if (! is_string($xml)) {
            $db = db_connect();

            $collectionCount = $db->table('collections')
                ->where('visibility', 'public')
                ->where('deleted_at', null)
                ->countAllResults();

            $itemCount = $db->table('items i')
                ->join('collections c', 'c.id = i.collection_id')
                ->where('i.status', 'published')
                ->where('i.deleted_at', null)
                ->where('c.deleted_at', null)
                ->where('c.visibility', 'public')
                ->countAllResults();

            $sitemaps = [
                base_url('sitemap-pages.xml'),
            ];

            if ($collectionCount > 0) {
                $pages = (int) ceil($collectionCount / self::URLS_PER_SITEMAP);

                for ($page = 1; $page <= $pages; $page++) {
                    $sitemaps[] = base_url('sitemap-collections-' . $page . '.xml');
                }
            }

            if ($itemCount > 0) {
                $pages = (int) ceil($itemCount / self::URLS_PER_SITEMAP);

                for ($page = 1; $page <= $pages; $page++) {
                    $sitemaps[] = base_url('sitemap-items-' . $page . '.xml');
                }
            }

            $xml = $this->renderSitemapIndex($sitemaps);
            $cache->save('sitemap:index', $xml, self::CACHE_TTL);
        }

        return $this->xmlResponse($xml);
    }

    public function pages(): ResponseInterface
    {
        $xml = $this->cached('sitemap:pages', function (): string {
            return $this->renderUrlSet([
                ['loc' => base_url(), 'lastmod' => null],
            ]);
        });

        return $this->xmlResponse($xml);
    }

    public function collections(int $page): ResponseInterface
    {
        if ($page < 1) {
            return $this->response->setStatusCode(404);
        }

        $xml = $this->cached('sitemap:collections:' . $page, function () use ($page): string {
            $rows = db_connect()->table('collections')
                ->select('slug, updated_at')
                ->where('visibility', 'public')
                ->where('deleted_at', null)
                ->orderBy('id', 'ASC')
                ->get(self::URLS_PER_SITEMAP, ($page - 1) * self::URLS_PER_SITEMAP)
                ->getResultArray();

            $urls = [];

            foreach ($rows as $row) {
                $urls[] = [
                    'loc' => base_url('collections/' . $row['slug']),
                    'lastmod' => $row['updated_at'] ?? null,
                ];
            }

            return $this->renderUrlSet($urls);
        });

        return $this->xmlResponse($xml);
    }

    public function items(int $page): ResponseInterface
    {
        if ($page < 1) {
            return $this->response->setStatusCode(404);
        }

        $xml = $this->cached('sitemap:items:' . $page, function () use ($page): string {
            $rows = db_connect()->table('items i')
                ->select('i.slug, i.updated_at')
                ->join('collections c', 'c.id = i.collection_id')
                ->where('i.status', 'published')
                ->where('i.deleted_at', null)
                ->where('c.deleted_at', null)
                ->where('c.visibility', 'public')
                ->orderBy('i.id', 'ASC')
                ->get(self::URLS_PER_SITEMAP, ($page - 1) * self::URLS_PER_SITEMAP)
                ->getResultArray();

            $urls = [];

            foreach ($rows as $row) {
                $urls[] = [
                    'loc' => base_url('items/' . $row['slug']),
                    'lastmod' => $row['updated_at'] ?? null,
                ];
            }

            return $this->renderUrlSet($urls);
        });

        return $this->xmlResponse($xml);
    }

    private function cached(string $key, callable $callback): string
    {
        $cache = cache();
        $value = $cache->get($key);

        if (is_string($value)) {
            return $value;
        }

        $value = $callback();
        $cache->save($key, $value, self::CACHE_TTL);

        return $value;
    }

    /**
     * @param list<string> $sitemaps
     */
    private function renderSitemapIndex(array $sitemaps): string
    {
        $xml = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($sitemaps as $url) {
            $xml[] = '  <sitemap>';
            $xml[] = '    <loc>' . $this->xmlEscape($url) . '</loc>';
            $xml[] = '  </sitemap>';
        }

        $xml[] = '</sitemapindex>';

        return implode("\n", $xml);
    }

    /**
     * @param list<array{loc: string, lastmod: mixed}> $urls
     */
    private function renderUrlSet(array $urls): string
    {
        $xml = [
            '<?xml version="1.0" encoding="UTF-8"?>',
            '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">',
        ];

        foreach ($urls as $url) {
            $xml[] = '  <url>';
            $xml[] = '    <loc>' . $this->xmlEscape($url['loc']) . '</loc>';

            $lastmod = $this->formatLastmod($url['lastmod']);

            if ($lastmod !== null) {
                $xml[] = '    <lastmod>' . $this->xmlEscape($lastmod) . '</lastmod>';
            }

            $xml[] = '  </url>';
        }

        $xml[] = '</urlset>';

        return implode("\n", $xml);
    }

    private function formatLastmod(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $timestamp = strtotime($value);

        return $timestamp === false ? null : date(DATE_W3C, $timestamp);
    }

    private function xmlEscape(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function xmlResponse(string $xml): ResponseInterface
    {
        return $this->response
            ->setContentType('application/xml', 'UTF-8')
            ->setHeader('Cache-Control', 'public, max-age=' . self::CACHE_TTL)
            ->setBody($xml);
    }
}
