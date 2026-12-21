<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use CodeIgniter\Throttle\Throttler;
use Config\Services;
use Tests\Support\ItemFeatureFixtures;

/**
 * Public like / unlike endpoints (Emun\ItemLikeController) and the
 * like state shown on the public item page.
 *
 * @internal
 */
final class ItemLikeControllerTest extends CIUnitTestCase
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

		$owner              = $this->createUser('author');
		$this->ownerId      = (int) $owner->id;
		$this->collectionId = $this->createCollection($this->ownerId);
	}

	protected function tearDown(): void
	{
		Services::resetSingle('throttler');
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	public function testGuestLikeOnlyMovesTheCounter(): void
	{
		$itemId = $this->publicItem();

		$response = $this->ajaxPost("items/{$itemId}/like");

		$response->assertStatus(200);
		$this->assertSame(['likes' => 1, 'liked' => true], $this->json($response));
		$this->assertSame(1, $this->likeCount($itemId));
		$this->assertSame(0, $this->likeRows($itemId));
	}

	public function testGuestUnlikeLowersTheCounterButNotBelowZero(): void
	{
		$itemId = $this->publicItem();

		$this->ajaxPost("items/{$itemId}/like");
		$this->ajaxPost("items/{$itemId}/unlike")->assertStatus(200);
		$this->assertSame(0, $this->likeCount($itemId));

		$response = $this->ajaxPost("items/{$itemId}/unlike");

		$this->assertSame(['likes' => 0, 'liked' => false], $this->json($response));
		$this->assertSame(0, $this->likeCount($itemId));
	}

	public function testUserLikeIsRecordedOnce(): void
	{
		$itemId = $this->publicItem();
		$user   = $this->createUser('user');

		$this->ajaxPost("items/{$itemId}/like", $user)->assertStatus(200);
		$response = $this->ajaxPost("items/{$itemId}/like", $user);

		$this->assertSame(['likes' => 1, 'liked' => true], $this->json($response));
		$this->assertSame(1, $this->likeRows($itemId, (int) $user->id));
	}

	public function testUserUnlikeRemovesOnlyAnExistingLike(): void
	{
		$itemId = $this->publicItem();
		$user   = $this->createUser('user');
		$other  = $this->createUser('user');

		// A guest like the user's unlike must not take away.
		$this->ajaxPost("items/{$itemId}/like");

		$this->ajaxPost("items/{$itemId}/unlike", $user);
		$this->assertSame(1, $this->likeCount($itemId));

		$this->ajaxPost("items/{$itemId}/like", $other);
		$this->assertSame(2, $this->likeCount($itemId));

		$response = $this->ajaxPost("items/{$itemId}/unlike", $other);

		$this->assertSame(['likes' => 1, 'liked' => false], $this->json($response));
		$this->assertSame(0, $this->likeRows($itemId));
	}

	public function testRequestWithoutAjaxHeaderIsRejected(): void
	{
		$itemId = $this->publicItem();

		$this->post("items/{$itemId}/like")->assertStatus(400);
		$this->assertSame(0, $this->likeCount($itemId));
	}

	public function testItemsThatAreNotPublicCannotBeLiked(): void
	{
		$draftId = $this->createItem($this->ownerId, [
			'collection_id' => $this->collectionId,
			'status'        => 'draft',
		]);

		$this->db->table('collections')->insert([
			'created_by' => $this->ownerId,
			'name'       => 'Private collection',
			'slug'       => 'private-' . bin2hex(random_bytes(4)),
			'visibility' => 'private',
		]);

		$privateId = $this->createItem($this->ownerId, [
			'collection_id' => (int) $this->db->insertID(),
			'status'        => 'published',
		]);

		$this->ajaxPost("items/{$draftId}/like")->assertStatus(404);
		$this->ajaxPost("items/{$privateId}/like")->assertStatus(404);
		$this->ajaxPost('items/999999/like')->assertStatus(404);

		$this->assertSame(0, $this->likeCount($draftId));
		$this->assertSame(0, $this->likeCount($privateId));
	}

	public function testThrottledRequestIsRejected(): void
	{
		$itemId = $this->publicItem();

		$this->allowRequests(false);

		$this->ajaxPost("items/{$itemId}/like")->assertStatus(429);
		$this->assertSame(0, $this->likeCount($itemId));
	}

	public function testItemPageShowsTheUsersLikeState(): void
	{
		$itemId = $this->publicItem();
		$slug   = $this->fetchItem($itemId)['slug'];
		$user   = $this->createUser('user');

		$this->ajaxPost("items/{$itemId}/like", $user);

		$liked = $this->actingAs($user)->get("items/{$slug}");
		$liked->assertStatus(200);
		$liked->assertSee('aria-pressed="true"');
		$liked->assertDontSee('data-like-guest');

		auth()->logout();

		$guest = $this->get("items/{$slug}");
		$guest->assertSee('aria-pressed="false"');
		$guest->assertSee('data-like-guest');
	}

	private function publicItem(): int
	{
		return $this->createItem($this->ownerId, [
			'collection_id' => $this->collectionId,
			'status'        => 'published',
		]);
	}

	private function ajaxPost(string $path, ?User $user = null): TestResponse
	{
		$request = $user !== null ? $this->actingAs($user) : $this;

		return $request
			->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
			->post($path);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function json(TestResponse $response): array
	{
		return json_decode($response->getJSON(), true);
	}

	private function likeCount(int $itemId): int
	{
		$row = $this->db->table('item_counters')
			->where('item_id', $itemId)
			->get()
			->getRowArray();

		return (int) ($row['like_count'] ?? 0);
	}

	private function likeRows(int $itemId, ?int $userId = null): int
	{
		$builder = $this->db->table('item_likes')->where('item_id', $itemId);

		if ($userId !== null) {
			$builder->where('user_id', $userId);
		}

		return $builder->countAllResults();
	}

	private function allowRequests(bool $allowed): void
	{
		$throttler = $this->createMock(Throttler::class);
		$throttler->method('check')->willReturn($allowed);

		Services::injectMock('throttler', $throttler);
	}
}
