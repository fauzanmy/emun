<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * Public URLs must not let visitors create unlimited cache entries.
 *
 * @internal
 */
final class PublicUrlLimitsTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpItemFixtures();
	}

	protected function tearDown(): void
	{
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	public function testSitemapBeyondTheLastPageIsNotFoundAndNotCached(): void
	{
		$this->assertSame(200, $this->get('sitemap-items-1.xml')->response()->getStatusCode());
		$this->assertSame(404, $this->get('sitemap-items-2.xml')->response()->getStatusCode());
		$this->assertNull(cache()->get('sitemap_items_2'));
	}

	public function testHugeSitemapNumberIsNotFound(): void
	{
		$this->expectException(PageNotFoundException::class);

		$this->get('sitemap-items-99999999999999999999.xml');
	}

	public function testItemSlugInAnotherLetterCaseIsNeverServedAsAPage(): void
	{
		$user = $this->createUser('author');
		$this->createItem((int) $user->id, [
			'slug'          => 'demo-item',
			'status'        => 'published',
			'collection_id' => $this->createCollection((int) $user->id),
		]);

		$this->assertSame(200, $this->get('items/demo-item')->response()->getStatusCode());

		try {
			$response = $this->get('items/DEMO-ITEM');
		} catch (PageNotFoundException) {
			// Case-sensitive databases do not match the slug at all.
			return;
		}

		$this->assertSame(301, $response->response()->getStatusCode());
		$this->assertStringEndsWith('items/demo-item', $response->response()->getHeaderLine('Location'));
	}
}
