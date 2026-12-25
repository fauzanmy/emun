<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Cache;

use App\Libraries\Cache\GuestPageCache;
use CodeIgniter\Database\Query;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\Response;
use CodeIgniter\HTTP\SiteURI;
use CodeIgniter\HTTP\UserAgent;
use CodeIgniter\Test\CIUnitTestCase;
use Config\App;

/**
 * @internal
 */
final class GuestPageCacheTest extends CIUnitTestCase
{
	/**
	 * @var array<string, mixed>|null
	 */
	private ?array $sessionBackup = null;

	protected function setUp(): void
	{
		parent::setUp();

		// A started session makes every request "maybe signed in".
		$this->sessionBackup = $_SESSION ?? null;
		unset($_SESSION);

		GuestPageCache::clear();
		GuestPageCache::reset();
	}

	protected function tearDown(): void
	{
		GuestPageCache::clear();
		GuestPageCache::reset();

		if ($this->sessionBackup !== null) {
			$_SESSION = $this->sessionBackup;
		}

		parent::tearDown();
	}

	public function testGuestPageIsStoredThenServed(): void
	{
		$this->renderAndStore($this->request('items/demo'), '<p>first</p>');

		$cached = GuestPageCache::fetch($this->request('items/demo'), $this->response());

		$this->assertNotNull($cached);
		$this->assertSame('<p>first</p>', $cached->getBody());
		$this->assertSame('HIT', $cached->getHeaderLine(GuestPageCache::HEADER));
	}

	public function testPageThatDidNotOptInIsNotStored(): void
	{
		$response = $this->response('<p>search</p>');

		GuestPageCache::store($this->request('search'), $response);

		$this->assertNull(GuestPageCache::fetch($this->request('search'), $this->response()));
	}

	public function testRequestWithSessionCookieIsNeitherServedNorStored(): void
	{
		$this->renderAndStore($this->request('items/demo'), '<p>guest</p>');

		$signedIn = $this->request('items/demo', [], ['ci_session' => 'abc']);

		$this->assertNull(GuestPageCache::fetch($signedIn, $this->response()));

		GuestPageCache::clear();
		$this->renderAndStore($signedIn, '<p>member</p>');

		$this->assertNull(GuestPageCache::fetch($this->request('items/demo'), $this->response()));
	}

	public function testRememberMeCookieBypassesCache(): void
	{
		$this->renderAndStore($this->request('items/demo'), '<p>guest</p>');

		$remembered = $this->request('items/demo', [], ['remember' => 'token']);

		$this->assertNull(GuestPageCache::fetch($remembered, $this->response()));
	}

	public function testResponseSettingACookieIsNotStored(): void
	{
		GuestPageCache::fetch($this->request('items/demo'), $this->response());
		GuestPageCache::allow(60);

		$response = $this->response('<p>with cookie</p>');
		$response->setCookie('anything', 'value');

		GuestPageCache::store($this->request('items/demo'), $response);

		$this->assertNull(GuestPageCache::fetch($this->request('items/demo'), $this->response()));
	}

	public function testOnlyNumericPageParameterIsCached(): void
	{
		$this->renderAndStore($this->request('collections/demo', ['page' => '2']), '<p>page 2</p>', 2);

		$this->assertSame(
			'<p>page 2</p>',
			GuestPageCache::fetch($this->request('collections/demo', ['page' => '2']), $this->response())?->getBody()
		);
		$this->assertNull(GuestPageCache::fetch($this->request('collections/demo'), $this->response()));

		// Any other query string bypasses the cache entirely.
		$this->renderAndStore($this->request('collections/demo', ['utm_source' => 'x']), '<p>utm</p>');
		$this->assertNull(GuestPageCache::fetch($this->request('collections/demo', ['utm_source' => 'x']), $this->response()));
		$this->assertNull(GuestPageCache::fetch($this->request('collections/demo', ['page' => 'abc']), $this->response()));
	}

	public function testPageBeyondThePageCountIsNotStored(): void
	{
		foreach (['3', '999999', '0', '02'] as $page) {
			$request = $this->request('collections/demo', ['page' => $page]);
			$this->renderAndStore($request, '<p>beyond</p>', 2);

			$this->assertNull(GuestPageCache::fetch($request, $this->response()), 'page=' . $page);
		}
	}

	public function testContentWriteClearsCache(): void
	{
		$this->renderAndStore($this->request('items/demo'), '<p>old</p>');

		GuestPageCache::noteQuery($this->query("UPDATE `items` SET `status` = 'draft' WHERE `id` = 1"));
		GuestPageCache::flushIfDirty();

		$this->assertNull(GuestPageCache::fetch($this->request('items/demo'), $this->response()));
	}

	public function testReadsAndCounterWritesKeepCache(): void
	{
		$this->renderAndStore($this->request('items/demo'), '<p>kept</p>');

		GuestPageCache::noteQuery($this->query('SELECT * FROM `items`'));
		GuestPageCache::noteQuery($this->query('UPDATE `item_counters` SET `view_count` = view_count + 1 WHERE `item_id` = 1'));
		GuestPageCache::flushIfDirty();

		$this->assertNotNull(GuestPageCache::fetch($this->request('items/demo'), $this->response()));
	}

	private function renderAndStore(IncomingRequest $request, string $body, int $pageCount = 1): void
	{
		// Same order as a real request: the filter runs, then the controller opts in.
		GuestPageCache::fetch($request, $this->response());
		GuestPageCache::allow(60, $pageCount);
		GuestPageCache::store($request, $this->response($body));
	}

	/**
	 * @param array<string, string> $get
	 * @param array<string, string> $cookies
	 */
	private function request(string $path, array $get = [], array $cookies = []): IncomingRequest
	{
		$config  = config(App::class);
		$request = new IncomingRequest($config, new SiteURI($config, $path), null, new UserAgent());

		$request->setMethod('GET');
		$request->setGlobal('get', $get);
		$request->setGlobal('cookie', $cookies);

		return $request;
	}

	private function response(string $body = ''): Response
	{
		$response = new Response(config(App::class));

		return $response
			->setStatusCode(200)
			->setContentType('text/html')
			->setBody($body);
	}

	private function query(string $sql): Query
	{
		return (new Query(db_connect()))->setQuery($sql);
	}
}
