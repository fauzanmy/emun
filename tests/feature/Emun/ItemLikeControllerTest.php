<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Items\ItemLikeService;
use CodeIgniter\Exceptions\PageNotFoundException;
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
 * The public like endpoint (Emun\ItemLikeController): one like per
 * signed-in user, or per IP address for guests; no unlike.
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

	public function testGuestLikeIsCountedOncePerIpAddress(): void
	{
		$itemId = $this->publicItem();

		// CodeIgniter reads the user agent from the server variables.
		service('superglobals')->setServer('HTTP_USER_AGENT', 'Emun-Test-Agent');

		try {
			$response = $this->ajaxPost("items/{$itemId}/like");
		} finally {
			service('superglobals')->unsetServer('HTTP_USER_AGENT');
		}

		$response->assertStatus(200);
		$this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));
		$this->assertSame(['likes' => 1, 'liked' => true], $this->json($response));

		// Liking again from the same address changes nothing.
		$this->assertSame(['likes' => 1, 'liked' => true], $this->json($this->ajaxPost("items/{$itemId}/like")));
		$this->assertSame(1, $this->likeCount($itemId));

		$rows = $this->likeRowsFor($itemId);
		$this->assertCount(1, $rows);
		$this->assertNull($rows[0]['user_id']);
		$this->assertNotFalse(filter_var($rows[0]['ip_address'], FILTER_VALIDATE_IP));
		$this->assertSame('Emun-Test-Agent', $rows[0]['user_agent']);
		$this->assertNotNull($rows[0]['created_at']);
	}

	public function testGuestFromAnotherIpAddressAddsALike(): void
	{
		$itemId = $this->publicItem();

		(new ItemLikeService())->like($itemId, null, '2001:db8::7', null);

		$response = $this->ajaxPost("items/{$itemId}/like");

		$this->assertSame(['likes' => 2, 'liked' => true], $this->json($response));
		$this->assertCount(2, $this->likeRowsFor($itemId));
	}

	public function testUserLikeIsCountedOnceWhateverTheIpAddress(): void
	{
		$itemId = $this->publicItem();
		$user   = $this->createUser('user');

		// Liked earlier from another address.
		(new ItemLikeService())->like($itemId, (int) $user->id, '203.0.113.7', null);

		$response = $this->ajaxPost("items/{$itemId}/like", $user);

		$this->assertSame(['likes' => 1, 'liked' => true], $this->json($response));
		$this->assertCount(1, $this->likeRowsFor($itemId));
	}

	public function testUserAndGuestOnTheSameIpAddressAreCountedApart(): void
	{
		$itemId = $this->publicItem();
		$user   = $this->createUser('user');

		$this->ajaxPost("items/{$itemId}/like");
		$response = $this->ajaxPost("items/{$itemId}/like", $user);

		$this->assertSame(['likes' => 2, 'liked' => true], $this->json($response));

		$rows = $this->likeRowsFor($itemId);
		$this->assertSame([null, (string) $user->id], array_map(
			static fn ($id) => $id === null ? null : (string) $id,
			array_column($rows, 'user_id')
		));
		$this->assertSame($rows[0]['ip_address'], $rows[1]['ip_address']);
	}

	public function testDeletedUsersLikeIsKept(): void
	{
		$itemId = $this->publicItem();
		$user   = $this->createUser('user');

		$this->ajaxPost("items/{$itemId}/like", $user);
		auth()->logout();

		$this->db->table('users')->where('id', $user->id)->delete();

		$rows = $this->likeRowsFor($itemId);
		$this->assertCount(1, $rows);
		$this->assertNull($rows[0]['user_id']);
		$this->assertSame(1, $this->likeCount($itemId));
	}

	public function testThereIsNoUnlike(): void
	{
		$itemId = $this->publicItem();

		$this->ajaxPost("items/{$itemId}/like");

		$this->expectException(PageNotFoundException::class);
		$this->ajaxPost("items/{$itemId}/unlike");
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

	public function testItemPageIsTheSameForEveryVisitor(): void
	{
		$itemId = $this->publicItem();
		$slug   = $this->fetchItem($itemId)['slug'];
		$user   = $this->createUser('user');

		$this->ajaxPost("items/{$itemId}/like", $user);

		// The like state comes from the counts request, not from the page.
		$page = $this->actingAs($user)->get("items/{$slug}");
		$page->assertStatus(200);
		$page->assertSee('aria-pressed="false"');
		$page->assertSee('data-like-url');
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

	/**
	 * @return list<array<string, mixed>>
	 */
	private function likeRowsFor(int $itemId): array
	{
		return $this->db->table('item_likes')
			->where('item_id', $itemId)
			->orderBy('id', 'ASC')
			->get()
			->getResultArray();
	}

	private function allowRequests(bool $allowed): void
	{
		$throttler = $this->createMock(Throttler::class);
		$throttler->method('check')->willReturn($allowed);

		Services::injectMock('throttler', $throttler);
	}
}
