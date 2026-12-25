<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Tests\Support\FileFeatureFixtures;
use Tests\Support\ItemFeatureFixtures;

/**
 * Internal collections: readable by any signed-in user, hidden from
 * guests and from the sitemap. Private collections stay hidden.
 *
 * @internal
 */
final class InternalCollectionTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;
	use FileFeatureFixtures;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	private int $collectionId;

	private string $title;

	private string $itemPath;

	private string $collectionPath;

	private int $fileId;

	protected function setUp(): void
	{
		parent::setUp();

		if (auth()->loggedIn()) {
			auth()->logout();
		}

		Services::resetSingle('redirectresponse');

		$this->setUpItemFixtures();
		$this->setUpFileFixtures();

		$ownerId            = (int) $this->createUser('author')->id;
		$this->collectionId = $this->createCollection($ownerId);
		$this->setVisibility('internal');

		$slug        = 'internal-' . bin2hex(random_bytes(5));
		$this->title = 'Title ' . $slug;

		$itemId = $this->createItem($ownerId, [
			'collection_id' => $this->collectionId,
			'status'        => 'published',
			'title'         => $this->title,
			'slug'          => $slug,
		]);

		$this->fileId   = $this->createFile($itemId, ['access' => 'public'], "%PDF-1.4\n%%EOF\n");
		$this->itemPath = "items/{$slug}";

		$collection = $this->db->table('collections')
			->where('id', $this->collectionId)
			->get()
			->getRowArray();

		$this->collectionPath = 'collections/' . $collection['slug'];
	}

	protected function tearDown(): void
	{
		$this->tearDownFileFixtures();
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	private function setVisibility(string $visibility): void
	{
		$this->db->table('collections')
			->where('id', $this->collectionId)
			->update(['visibility' => $visibility]);
	}

	private function visit(string $path, bool $signedIn): TestResponse
	{
		return $signedIn
			? $this->actingAs($this->createUser('user'))->get($path)
			: $this->get($path);
	}

	private function assertHidden(string $path, bool $signedIn): void
	{
		try {
			$status = $this->visit($path, $signedIn)->response()->getStatusCode();
		} catch (PageNotFoundException) {
			$status = 404;
		}

		$this->assertSame(404, $status, $path);
	}

	public function testGuestCannotOpenInternalContent(): void
	{
		$this->assertHidden($this->itemPath, false);
		$this->assertHidden($this->collectionPath, false);
		$this->assertHidden("download/{$this->fileId}", false);
	}

	public function testGuestSearchDoesNotListInternalItems(): void
	{
		$this->get('search', ['q' => $this->title])->assertDontSee($this->itemPath);
	}

	public function testSignedInUserOpensTheItem(): void
	{
		$response = $this->visit($this->itemPath, true);

		$response->assertStatus(200);
		$response->assertSee($this->title);
	}

	public function testSignedInUserOpensTheCollection(): void
	{
		$response = $this->visit($this->collectionPath, true);

		$response->assertStatus(200);
		$response->assertSee($this->title);
	}

	public function testSignedInUserFindsTheItemInSearch(): void
	{
		$this->actingAs($this->createUser('user'))
			->get('search', ['q' => $this->title])
			->assertSee($this->itemPath);
	}

	public function testSignedInUserDownloadsThePublicFileWithoutCaching(): void
	{
		$sent = $this->sentFile($this->visit("download/{$this->fileId}", true));

		$this->assertSame('private, no-store', $sent->getHeaderLine('Cache-Control'));
	}

	public function testPrivateCollectionStaysHiddenFromSignedInUsers(): void
	{
		$this->setVisibility('private');

		$this->assertHidden($this->itemPath, true);
		$this->assertHidden($this->collectionPath, true);
		$this->assertHidden("download/{$this->fileId}", true);
	}

	public function testSitemapNeverListsInternalItems(): void
	{
		$body = (string) $this->visit('sitemap-items-1.xml', true)->response()->getBody();

		$this->assertStringNotContainsString($this->itemPath, $body);
	}
}
