<?php

declare(strict_types=1);

namespace App\Libraries\Cache;

use App\Libraries\Auth\AuthCookies;
use CodeIgniter\Database\Query;
use CodeIgniter\HTTP\DownloadResponse;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RedirectResponse;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Throwable;

/**
 * Server-side full page cache for guests.
 *
 * Safety rules:
 * - Only pages that opt in with allow() are stored.
 * - Only GET requests that carry no session or remember-me cookie are
 *   served from or stored in the cache: a signed-in user always gets a
 *   freshly rendered page.
 * - A response that sets any cookie, or rendered while a session was
 *   started, is never stored (fail-safe if a page touches the session).
 * - Only the "page" query parameter (digits) is part of the key, and only
 *   pages up to the page count given to allow() are stored; any other
 *   query string bypasses the cache, so random parameters cannot fill
 *   the disk and filtered pages are never mixed up.
 * - Any write to content tables clears the whole page cache at the end
 *   of the request, so unpublished or deleted content disappears at once.
 */
final class GuestPageCache
{
	public const HEADER = 'X-Emun-Cache';

	private const PREFIX = 'emunpage_';

	/**
	 * Tables whose changes can alter a public page.
	 */
	private const CONTENT_TABLES = [
		'items',
		'collections',
		'tags',
		'item_tags',
		'item_files',
		'settings',
	];

	/**
	 * Response headers that are never replayed from the cache.
	 */
	private const SKIPPED_HEADERS = ['set-cookie', 'date', 'content-length', 'x-emun-cache'];

	private static int $ttl = 0;

	private static int $pageCount = 1;

	private static bool $served = false;

	private static bool $dirty = false;

	private static bool $shutdownRegistered = false;

	/**
	 * Lets the current page be stored for guests.
	 *
	 * @param int $pageCount Number of real pages; a higher "page" is not stored.
	 */
	public static function allow(?int $ttl = null, int $pageCount = 1): void
	{
		self::$ttl       = max(0, $ttl ?? self::configuredTtl());
		self::$pageCount = max(1, $pageCount);
	}

	/**
	 * Clears the per-request state (worker mode, tests).
	 */
	public static function reset(): void
	{
		self::$ttl       = 0;
		self::$pageCount = 1;
		self::$served    = false;
	}

	/**
	 * Returns the cached response for this request, if any.
	 */
	public static function fetch(RequestInterface $request, ResponseInterface $response): ?ResponseInterface
	{
		self::reset();

		$key = self::key($request);

		if ($key === null) {
			return null;
		}

		try {
			$cached = cache()->get($key);
		} catch (Throwable) {
			return null;
		}

		if (! is_array($cached) || ! isset($cached['body'], $cached['headers']) || ! is_string($cached['body'])) {
			return null;
		}

		foreach ((array) $cached['headers'] as $name => $value) {
			$response->setHeader((string) $name, (string) $value);
		}

		self::$served = true;

		return $response
			->setStatusCode(200)
			->setHeader(self::HEADER, 'HIT')
			->setBody($cached['body']);
	}

	/**
	 * Stores the rendered response when every safety rule holds.
	 */
	public static function store(RequestInterface $request, ResponseInterface $response): void
	{
		if (self::$served || self::$ttl <= 0 || ! $request instanceof IncomingRequest) {
			return;
		}

		$ttl       = self::$ttl;
		self::$ttl = 0;

		$key = self::key($request);

		if (
			$key === null
			|| (int) ($request->getGet('page') ?? 1) > self::$pageCount
			|| $response instanceof DownloadResponse
			|| $response instanceof RedirectResponse
			|| $response->getStatusCode() !== 200
			|| ! str_contains($response->getHeaderLine('Content-Type'), 'text/html')
			|| $response->getCookies() !== []
			|| $response->hasHeader('Set-Cookie')
			|| isset($_SESSION)
		) {
			return;
		}

		$body = $response->getBody();

		if (! is_string($body) || $body === '') {
			return;
		}

		$headers = [];

		foreach ($response->headers() as $name => $header) {
			if (in_array(strtolower((string) $name), self::SKIPPED_HEADERS, true)) {
				continue;
			}

			$headers[(string) $name] = $response->getHeaderLine((string) $name);
		}

		try {
			cache()->save($key, ['headers' => $headers, 'body' => $body], $ttl);
		} catch (Throwable $e) {
			log_message('warning', 'Guest page cache: unable to store page: {message}', [
				'message' => $e->getMessage(),
			]);

			return;
		}

		$response->setHeader(self::HEADER, 'MISS');
	}

	/**
	 * Marks the cache stale when a query writes to a content table.
	 * Bound to the DBQuery event.
	 */
	public static function noteQuery(Query $query): void
	{
		if (self::$dirty || ! $query->isWriteType()) {
			return;
		}

		$pattern = '/^\s*(?:INSERT(?:\s+IGNORE)?\s+INTO|REPLACE\s+INTO|UPDATE(?:\s+IGNORE)?|DELETE\s+FROM|TRUNCATE(?:\s+TABLE)?)\s+[`"\[]?(\w+)/i';

		if (preg_match($pattern, $query->getQuery(), $match) !== 1) {
			return;
		}

		$table  = strtolower($match[1]);
		$prefix = strtolower((string) db_connect()->DBPrefix);

		if ($prefix !== '' && str_starts_with($table, $prefix)) {
			$table = substr($table, strlen($prefix));
		}

		if (! in_array($table, self::CONTENT_TABLES, true)) {
			return;
		}

		self::$dirty = true;

		// Also covers CLI commands, where post_system never runs.
		if (! self::$shutdownRegistered) {
			self::$shutdownRegistered = true;
			register_shutdown_function([self::class, 'flushIfDirty']);
		}
	}

	/**
	 * Clears the cache once at the end of a request that changed content.
	 */
	public static function flushIfDirty(): void
	{
		if (! self::$dirty) {
			return;
		}

		self::$dirty = false;
		self::clear();
	}

	/**
	 * Removes every cached page.
	 */
	public static function clear(): void
	{
		try {
			cache()->deleteMatching(self::PREFIX . '*');
		} catch (Throwable) {
			// Handlers without pattern deletion: drop the whole cache.
			cache()->clean();
		}
	}

	private static function key(RequestInterface $request): ?string
	{
		if (
			self::configuredTtl() <= 0
			|| ! $request instanceof IncomingRequest
			|| $request->getMethod() !== 'GET'
			|| AuthCookies::mayBeSignedIn($request)
		) {
			return null;
		}

		$page = '';

		foreach ((array) $request->getGet() as $name => $value) {
			if ($name !== 'page' || ! is_string($value) || preg_match('/^[1-9]\d{0,5}$/D', $value) !== 1) {
				return null;
			}

			$page = $value;
		}

		$uri = $request->getUri();

		return self::PREFIX . md5($uri->getHost() . '|' . $uri->getPath() . '|' . $page);
	}

	private static function configuredTtl(): int
	{
		return (int) (config('Emun')->guestPageCacheTtl ?? 0);
	}
}
