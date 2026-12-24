<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use CodeIgniter\Throttle\Throttler;
use Config\Services;
use Tests\Support\ItemFeatureFixtures;

/**
 * The view beacon and the counts endpoint (Emun\ItemViewController) that
 * keep the counts on cached item pages current.
 *
 * @internal
 */
final class ItemCountsTest extends CIUnitTestCase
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

	private int $ownerId;

	private int $collectionId;

	protected function setUp(): void
	{
		parent::setUp();

		if (auth()->loggedIn()) {
			auth()->logout();
		}

		$this->setUpItemFixtures();
		$this->allowRequests(true);

		$this->ownerId      = (int) $this->createUser('author')->id;
		$this->collectionId = $this->createCollection($this->ownerId);
	}

	protected function tearDown(): void
	{
		Services::resetSingle('throttler');
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	public function testViewBeaconCountsAViewAndReturnsBothCounts(): void
	{
		$itemId = $this->publicItem();
		$this->ajax('post', "items/{$itemId}/like");

		$response = $this->ajax('post', "items/{$itemId}/view");

		$response->assertStatus(200);
		$this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));
		$this->assertSame(['views' => 1, 'likes' => 1, 'liked' => true], $this->json($response));
	}

	public function testCountsReturnsCurrentCountsWithoutCountingAView(): void
	{
		$itemId = $this->publicItem();
		$this->ajax('post', "items/{$itemId}/view");
		$this->ajax('post', "items/{$itemId}/like");

		$response = $this->ajax('post', "items/{$itemId}/counts");

		$response->assertStatus(200);
		$this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));
		$this->assertSame(['views' => 1, 'likes' => 1, 'liked' => true], $this->json($response));

		// Reading again counts nothing.
		$this->assertSame(['views' => 1, 'likes' => 1, 'liked' => true], $this->json($this->ajax('post', "items/{$itemId}/counts")));
	}

	public function testCountsForItemWithoutCounterRowAreZero(): void
	{
		$itemId = $this->publicItem();

		$this->assertSame(['views' => 0, 'likes' => 0, 'liked' => false], $this->json($this->ajax('post', "items/{$itemId}/counts")));
	}

	public function testCountsCannotBeReadWithGet(): void
	{
		$itemId = $this->publicItem();

		$this->expectException(PageNotFoundException::class);
		$this->ajax('get', "items/{$itemId}/counts");
	}

	public function testCountsReportTheSignedInUsersOwnLike(): void
	{
		$itemId = $this->publicItem();
		$user   = $this->createUser('user');

		// A guest on the same address liked it; the user has not.
		$this->ajax('post', "items/{$itemId}/like");

		$response = $this->actingAs($user)
			->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
			->post("items/{$itemId}/counts");

		$this->assertSame(['views' => 0, 'likes' => 1, 'liked' => false], $this->json($response));
	}

	public function testCountsAreHiddenForItemsThatAreNotPublic(): void
	{
		$draftId = $this->createItem($this->ownerId, [
			'collection_id' => $this->collectionId,
			'status'        => 'draft',
		]);

		$this->ajax('post', "items/{$draftId}/counts")->assertStatus(404);
		$this->ajax('post', 'items/999999/counts')->assertStatus(404);
	}

	public function testThrottledCountsRequestIsRejected(): void
	{
		$itemId = $this->publicItem();

		$this->allowRequests(false);

		$this->ajax('post', "items/{$itemId}/counts")->assertStatus(429);
	}

	private function publicItem(): int
	{
		return $this->createItem($this->ownerId, [
			'collection_id' => $this->collectionId,
			'status'        => 'published',
		]);
	}

	private function ajax(string $method, string $path): TestResponse
	{
		return $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->{$method}($path);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function json(TestResponse $response): array
	{
		return json_decode($response->getJSON(), true);
	}

	private function allowRequests(bool $allowed): void
	{
		$throttler = $this->createMock(Throttler::class);
		$throttler->method('check')->willReturn($allowed);

		Services::injectMock('throttler', $throttler);
	}
}
