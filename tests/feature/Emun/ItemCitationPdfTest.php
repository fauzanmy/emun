<?php

declare(strict_types=1);

namespace Tests\Feature\Emun;

use App\Libraries\Metadata\Fields\FieldTypeRegistry;
use App\Libraries\Metadata\MetadataSchemaManager;
use App\Libraries\Metadata\MetadataService;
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
 * The item PDF alias (emun.items.pdf) and citation_pdf_url on item pages.
 *
 * @internal
 */
final class ItemCitationPdfTest extends CIUnitTestCase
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

	private int $ownerId;
	private int $collectionId;
	private string $schemaDir;

	protected function setUp(): void
	{
		parent::setUp();

		if (auth()->loggedIn()) {
			auth()->logout();
		}

		Services::resetSingle('redirectresponse');
		Services::resetSingle('renderer');

		$this->setUpItemFixtures();
		$this->setUpFileFixtures();

		$this->schemaDir = sys_get_temp_dir() . '/emun-schemas-' . bin2hex(random_bytes(4));
		mkdir($this->schemaDir);
		file_put_contents($this->schemaDir . '/skripsi.json', json_encode([
			'label'    => 'Skripsi',
			'citation' => true,
			'fields'   => [
				[
					'name'   => 'creators',
					'label'  => 'Penulis',
					'type'   => 'repeater',
					'fields' => [['name' => 'name', 'label' => 'Nama', 'type' => 'text']],
				],
				['name' => 'date_issued', 'label' => 'Tahun', 'type' => 'text'],
			],
		]));

		Services::injectMock('metadata', new MetadataService(
			new MetadataSchemaManager(APPPATH . 'Schemas', $this->schemaDir),
			new FieldTypeRegistry()
		));

		$this->ownerId      = (int) $this->createUser('author')->id;
		$this->collectionId = $this->createCollection($this->ownerId);
	}

	protected function tearDown(): void
	{
		@unlink($this->schemaDir . '/skripsi.json');
		@rmdir($this->schemaDir);
		Services::resetSingle('metadata');

		$this->tearDownFileFixtures();
		$this->tearDownItemFixtures();

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $item
	 *
	 * @return array{id: int, slug: string}
	 */
	private function thesis(array $item = []): array
	{
		$slug = 'thesis-' . bin2hex(random_bytes(3));

		$id = $this->createItem($this->ownerId, array_merge([
			'collection_id'   => $this->collectionId,
			'status'          => 'published',
			'slug'            => $slug,
			'title'           => 'Sistem Rekomendasi',
			'metadata_schema' => 'skripsi',
			'metadata'        => json_encode([
				'creators'    => [['name' => 'Lestari, Rina']],
				'date_issued' => '2026',
			]),
		], $item));

		return ['id' => $id, 'slug' => $slug];
	}

	/**
	 * @param array<string, mixed> $file
	 */
	private function original(int $itemId, array $file = []): int
	{
		return $this->createFile($itemId, array_merge([
			'kind'          => 'original',
			'original_name' => 'Skripsi Rina.pdf',
		], $file), "%PDF-1.4\n%%EOF\n");
	}

	private function pdfUrl(string $slug, int $fileId, string $name = 'skripsi-rina.pdf'): string
	{
		return "items/{$slug}/files/{$fileId}/{$name}";
	}

	private function downloads(int $itemId): int
	{
		return (int) $this->db->table('item_counters')
			->where('item_id', $itemId)
			->get()
			->getRowArray()['download_count'];
	}

	private function page(string $slug): string
	{
		$result = $this->get('items/' . $slug);
		$result->assertStatus(200);

		return (string) $result->getBody();
	}

	private function assertNotFound(callable $request): void
	{
		try {
			$response = $request();
		} catch (PageNotFoundException) {
			$this->addToAssertionCount(1);

			return;
		}

		$this->assertInstanceOf(TestResponse::class, $response);
		$this->assertSame(404, $response->response()->getStatusCode());
	}

	// ------------------------------------------------------------------
	// Alias route
	// ------------------------------------------------------------------

	public function testGuestSeesAPublicPdfInlineAndItCountsAsADownload(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id']);

		$sent = $this->sentFile($this->get($this->pdfUrl($item['slug'], $fileId)));

		$this->assertStringStartsWith('inline', $sent->getHeaderLine('Content-Disposition'));
		$this->assertStringStartsWith('application/pdf', $sent->getHeaderLine('Content-Type'));
		$this->assertSame(1, $this->downloads($item['id']));
	}

	public function testTheFileNameInTheUrlIsOnlyCosmetic(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id']);

		$this->sentFile($this->get($this->pdfUrl($item['slug'], $fileId, 'anything.pdf')));
	}

	public function testAPublicAttachmentPdfIsServedToo(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id'], ['kind' => 'attachment']);

		$this->sentFile($this->get($this->pdfUrl($item['slug'], $fileId)));
	}

	public function testAFileOfAnotherItemIsNotFound(): void
	{
		$item   = $this->thesis();
		$other  = $this->thesis();
		$fileId = $this->original($other['id']);

		$this->assertNotFound(fn () => $this->get($this->pdfUrl($item['slug'], $fileId)));
		$this->assertSame(0, $this->downloads($other['id']));
	}

	public function testANonPdfFileIsNotFound(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id'], ['mime_type' => 'image/jpeg', 'original_name' => 'cover.jpg']);

		$this->assertNotFound(fn () => $this->get($this->pdfUrl($item['slug'], $fileId)));
	}

	public function testAThumbnailRowIsNotFound(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id'], ['kind' => 'thumbnail']);

		$this->assertNotFound(fn () => $this->get($this->pdfUrl($item['slug'], $fileId)));
	}

	public function testANameWithoutThePdfExtensionDoesNotMatchTheRoute(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id']);

		$this->assertNotFound(fn () => $this->get($this->pdfUrl($item['slug'], $fileId, 'skripsi')));
	}

	public function testUnknownSlugDraftItemAndNonPublicCollectionAreNotFound(): void
	{
		$draft   = $this->thesis(['status' => 'draft']);
		$draftId = $this->original($draft['id']);

		$this->assertNotFound(fn () => $this->get($this->pdfUrl('no-such-item', $draftId)));
		$this->assertNotFound(fn () => $this->get($this->pdfUrl($draft['slug'], $draftId)));

		$hidden = $this->thesis();
		$fileId = $this->original($hidden['id']);
		$this->db->table('collections')->where('id', $this->collectionId)->update(['visibility' => 'private']);

		$this->assertNotFound(fn () => $this->get($this->pdfUrl($hidden['slug'], $fileId)));
	}

	public function testAnAuthenticatedPdfSendsAGuestToTheLoginPage(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id'], ['access' => 'authenticated']);

		$response = $this->get($this->pdfUrl($item['slug'], $fileId));

		$this->assertSame(url_to('login'), $response->getRedirectUrl());
		$this->assertSame(0, $this->downloads($item['id']));
	}

	public function testAnAuthenticatedPdfIsSentToAUserWithoutBeingCached(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id'], ['access' => 'authenticated']);

		$sent = $this->sentFile($this->actingAs($this->createUser('user'))->get($this->pdfUrl($item['slug'], $fileId)));

		$this->assertSame('private, no-store', $sent->getHeaderLine('Cache-Control'));
	}

	public function testAPrivatePdfIsForbiddenForAnotherUser(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id'], ['access' => 'private']);

		$this->actingAs($this->createUser('user'))
			->get($this->pdfUrl($item['slug'], $fileId))
			->assertStatus(403);
	}

	// ------------------------------------------------------------------
	// citation_pdf_url on the item page
	// ------------------------------------------------------------------

	public function testOnePublicOriginalPdfBecomesTheLastCitationTag(): void
	{
		$item   = $this->thesis();
		$fileId = $this->original($item['id']);
		$this->original($item['id'], ['kind' => 'attachment', 'original_name' => 'form.pdf']);
		$this->original($item['id'], ['mime_type' => 'image/jpeg', 'original_name' => 'cover.jpg']);

		$body = $this->page($item['slug']);
		$url  = url_to('emun.items.pdf', $item['slug'], $fileId, 'skripsi-rina.pdf');

		$this->assertStringEndsWith("/items/{$item['slug']}/files/{$fileId}/skripsi-rina.pdf", $url);
		$this->assertStringContainsString(
			'<meta name="citation_publication_date" content="2026">' . "\n"
				. '<meta name="citation_pdf_url" content="' . esc($url) . '">',
			$body
		);

		// The printed URL serves the file.
		$this->sentFile($this->get($this->pdfUrl($item['slug'], $fileId)));
	}

	public function testSeveralPublicOriginalPdfsGiveNoPdfTag(): void
	{
		$item = $this->thesis();
		$this->original($item['id'], ['original_name' => 'bab-1.pdf']);
		$this->original($item['id'], ['original_name' => 'bab-2.pdf']);

		$body = $this->page($item['slug']);

		$this->assertStringContainsString('citation_title', $body);
		$this->assertStringNotContainsString('citation_pdf_url', $body);
	}

	public function testAnAttachmentPdfIsNeverUsedEvenWhenItIsTheOnlyOne(): void
	{
		$item = $this->thesis();
		$this->original($item['id'], ['kind' => 'attachment']);

		$this->assertStringNotContainsString('citation_pdf_url', $this->page($item['slug']));
	}

	public function testANonPublicPdfIsNeverUsedEvenForASignedInVisitor(): void
	{
		$item = $this->thesis();
		$this->original($item['id'], ['access' => 'authenticated']);

		$owner = auth()->getProvider()->findById($this->ownerId);
		$this->actingAs($owner);

		$this->assertStringNotContainsString('citation_pdf_url', $this->page($item['slug']));
	}

	public function testNoPdfTagWithoutTheRequiredTags(): void
	{
		$item = $this->thesis(['metadata' => json_encode(['creators' => [['name' => 'A']]])]);
		$this->original($item['id']);

		$this->assertStringNotContainsString('citation_', $this->page($item['slug']));
	}

	public function testGeneralSchemaItemWithAPdfGetsNoPdfTag(): void
	{
		$item = $this->thesis(['metadata_schema' => 'general']);
		$this->original($item['id']);

		$this->assertStringNotContainsString('citation_', $this->page($item['slug']));
	}
}
