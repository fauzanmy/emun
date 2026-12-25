<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Controllers\Dashboard\FileController;
use App\Libraries\Thumbnails\ThumbnailService;
use CodeIgniter\HTTP\Files\FileCollection;
use CodeIgniter\HTTP\Files\UploadedFile;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\ControllerTestTrait;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\TestResponse;
use Config\Services;
use Tests\Support\FileFeatureFixtures;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for the upload actions of Dashboard\FileController
 * (store and storeBatch).
 *
 * is_uploaded_file() is false outside a real HTTP upload, so these tests
 * call the controller directly with a request whose files pass isValid().
 * Route filters do not run here; FileControllerTest covers them.
 *
 * @internal
 */
final class FileUploadActionsTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use ControllerTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;
	use FileFeatureFixtures;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;
	protected $migrate     = true;
	protected $migrateOnce = true;
	protected $refresh     = false;

	protected function setUp(): void
	{
		parent::setUp();
		$this->setUpItemFixtures();
		$this->setUpFileFixtures();
	}

	protected function tearDown(): void
	{
		Services::resetSingle('request');
		Services::resetSingle('validation');
		$this->tearDownFileFixtures();
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	/**
	 * Run a FileController action as a POST with the given files.
	 *
	 * @param array<string, mixed>                           $post
	 * @param array<string, UploadedFile|list<UploadedFile>> $files
	 */
	private function runAction(User $user, string $method, array $post, array $files, mixed ...$params): TestResponse
	{
		$this->actingAs($user);

		$request = $this->request->withMethod('POST');
		$request->setGlobal('post', $post);
		$request->setGlobal('request', $post);

		$collection = new class ($files) extends FileCollection {
			/**
			 * @param array<string, UploadedFile|list<UploadedFile>> $fake
			 */
			public function __construct(private array $fake)
			{
			}

			public function all()
			{
				return $this->fake;
			}

			public function getFile(string $name)
			{
				$file = $this->fake[$name] ?? null;

				return $file instanceof UploadedFile ? $file : null;
			}

			public function getFileMultiple(string $name)
			{
				$files = $this->fake[$name] ?? null;

				return is_array($files) ? $files : null;
			}

			public function hasFile(string $fileID): bool
			{
				return isset($this->fake[$fileID]);
			}
		};

		$this->setPrivateProperty($request, 'files', $collection);
		Services::injectMock('request', $request);

		// The shared validator keeps the request its file rules were built
		// with; start a fresh one so uploaded[] sees these files.
		Services::resetSingle('validation');

		return $this->withRequest($request)
			->controller(FileController::class)
			->execute($method, ...$params);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function latestItem(): array
	{
		return $this->db->table('items')->orderBy('id', 'DESC')->get(1)->getRowArray();
	}

	/*
	|--------------------------------------------------------------------------
	| Store
	|--------------------------------------------------------------------------
	*/

	public function testStoreSavesAPrimaryOriginal(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$result = $this->runAction($author, 'store', [
			'kind'       => 'original',
			'is_primary' => '1',
		], [
			'file' => $this->fakeUpload($this->pdfContents(), "..\\dir/annual\x07report.pdf"),
		], $itemId);

		$this->assertRedirectToRoute($result, 'dashboard.files.index', $itemId);
		$result->assertSessionHas('success', 'File uploaded successfully.');

		$files = $this->itemFiles($itemId);
		$this->assertCount(1, $files);
		$this->assertSame('original', $files[0]['kind']);
		$this->assertTrue($this->flagSet($files[0]['is_primary']));
		$this->assertSame('public', $files[0]['access']);
		$this->assertSame('application/pdf', $files[0]['mime_type']);
		$this->assertSame('pdf', $files[0]['extension']);
		$this->assertSame('annualreport.pdf', $files[0]['original_name']);
		$this->assertMatchesRegularExpression('#^pdf/\d{4}/\d{2}/[0-9a-f]{32}\.pdf$#', $files[0]['path']);
		$this->assertTrue($this->objectExists($files[0]['path']));
	}

	public function testStoreSavesAnAttachmentWithItsAccessAndNeverAsPrimary(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$this->runAction($author, 'store', [
			'kind'       => 'attachment',
			'is_primary' => '1',
			'access'     => 'private',
		], [
			'file' => $this->fakeUpload($this->pdfContents(), 'appendix.pdf'),
		], $itemId);

		$files = $this->itemFiles($itemId);
		$this->assertCount(1, $files);
		$this->assertSame('attachment', $files[0]['kind']);
		$this->assertSame('private', $files[0]['access']);
		$this->assertFalse($this->flagSet($files[0]['is_primary']));
	}

	public function testStoreOfANewPrimaryOriginalClearsThePreviousOne(): void
	{
		$author   = $this->createUser('author');
		$itemId   = $this->createItem($author->id);
		$previous = $this->createFile($itemId, ['kind' => 'original', 'is_primary' => true]);

		$this->runAction($author, 'store', ['kind' => 'original', 'is_primary' => '1'], [
			'file' => $this->fakeUpload($this->pdfContents(), 'new.pdf'),
		], $itemId);

		$this->assertFalse($this->flagSet($this->fetchFile($previous)['is_primary']));
		$this->assertCount(2, $this->itemFiles($itemId));
	}

	public function testStoreOfAPrimaryImageCreatesItsThumbnail(): void
	{
		if (! extension_loaded('gd')) {
			$this->markTestSkipped('GD is required.');
		}

		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$result = $this->runAction($author, 'store', ['kind' => 'original', 'is_primary' => '1'], [
			'file' => $this->fakeUpload($this->jpegContents(), 'photo.jpg'),
		], $itemId);

		$result->assertSessionHas('success', 'File uploaded successfully.');

		$kinds = array_column($this->itemFiles($itemId), 'kind');
		sort($kinds);
		$this->assertSame(['original', 'thumbnail'], $kinds);
	}

	public function testStoreOfAThumbnailCreatesAThumbnailAsset(): void
	{
		if (! extension_loaded('gd')) {
			$this->markTestSkipped('GD is required.');
		}

		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$result = $this->runAction($author, 'store', ['kind' => 'thumbnail'], [
			'file' => $this->fakeUpload($this->jpegContents(), 'cover.jpg'),
		], $itemId);

		$this->assertRedirectToRoute($result, 'dashboard.files.index', $itemId);
		$result->assertSessionHas('success', 'Thumbnail uploaded successfully.');

		$files = $this->itemFiles($itemId);
		$this->assertCount(1, $files);
		$this->assertSame(ThumbnailService::KIND, $files[0]['kind']);
	}

	public function testStoreOfAThumbnailThatIsNotAnImageFails(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$result = $this->runAction($author, 'store', ['kind' => 'thumbnail'], [
			'file' => $this->fakeUpload($this->pdfContents(), 'cover.pdf'),
		], $itemId);

		$this->assertTrue($result->isRedirect());
		$errors = session('errors');
		$this->assertIsArray($errors);
		$this->assertArrayHasKey('file', $errors);
		$this->assertSame([], $this->itemFiles($itemId));
	}

	public function testStoreOfADisallowedTypeFailsWithItsMessage(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$result = $this->runAction($author, 'store', ['kind' => 'attachment'], [
			'file' => $this->fakeUpload("<?php echo 'x';\n", 'script.php'),
		], $itemId);

		$this->assertTrue($result->isRedirect());
		$result->assertSessionHas('errors', ['file' => 'This file type is not allowed.']);
		$this->assertSame([], $this->itemFiles($itemId));
	}

	public function testStoreOfAFileThatWasNotReallyUploadedFails(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$path   = $this->storageBase . '/in/plain.pdf';
		file_put_contents($path, $this->pdfContents());

		$result = $this->runAction($author, 'store', ['kind' => 'original'], [
			'file' => new UploadedFile($path, 'plain.pdf', null, (int) filesize($path), UPLOAD_ERR_OK),
		], $itemId);

		$this->assertTrue($result->isRedirect());
		$result->assertSessionHas('errors', ['file' => 'Invalid uploaded file.']);
		$this->assertSame([], $this->itemFiles($itemId));
	}

	/*
	|--------------------------------------------------------------------------
	| Batch upload
	|--------------------------------------------------------------------------
	*/

	public function testBatchCreatesOneDraftItemPerFile(): void
	{
		$editor = $this->createUser('editor');

		$result = $this->runAction($editor, 'storeBatch', [], [
			'files' => [
				$this->fakeUpload($this->pdfContents(), 'annual_report  2025.pdf'),
				// finfo needs a few consistent rows to report text/csv.
				$this->fakeUpload("name,age,city\nAli,30,Medan\nBudi,25,Padang\nCici,41,Jakarta\n", 'figures.csv'),
			],
		]);

		$result->assertOK();
		$result->assertSee('Processed: 2');
		$result->assertSee('Successful: 2');

		$items = $this->db->table('items')->orderBy('id', 'ASC')->get()->getResultArray();
		$this->assertCount(2, $items);

		$this->assertSame('annual report 2025', $items[0]['title']);
		$this->assertSame('document', $items[0]['item_type']);
		$this->assertSame('dataset', $items[1]['item_type']);

		foreach ($items as $item) {
			$this->assertSame('draft', $item['status']);
			$this->assertNull($item['collection_id']);
			$this->assertNull($item['metadata_schema']);
			$this->assertSame((int) $editor->id, (int) $item['owner_id']);
			$this->assertSame((int) $editor->id, (int) $item['created_by']);
			$this->assertNotSame('', (string) $item['slug']);

			$files = $this->itemFiles((int) $item['id']);
			$this->assertCount(1, $files);
			$this->assertSame('original', $files[0]['kind']);
			$this->assertTrue($this->flagSet($files[0]['is_primary']));
		}
	}

	public function testBatchDetectsImageItemsAndCreatesTheirThumbnail(): void
	{
		if (! extension_loaded('gd')) {
			$this->markTestSkipped('GD is required.');
		}

		$editor = $this->createUser('editor');

		$this->runAction($editor, 'storeBatch', [], [
			'files' => [$this->fakeUpload($this->jpegContents(), 'holiday.jpg')],
		]);

		$item = $this->latestItem();
		$this->assertSame('holiday', $item['title']);
		$this->assertSame('image', $item['item_type']);

		$kinds = array_column($this->itemFiles((int) $item['id']), 'kind');
		sort($kinds);
		$this->assertSame(['original', 'thumbnail'], $kinds);
	}

	public function testBatchMapsAudioAndVideoTypes(): void
	{
		$editor = $this->createUser('editor');

		// Minimal headers finfo recognises.
		$mp3  = "ID3\x03\x00\x00\x00\x00\x00\x00" . str_repeat("\xFF\xFB\x90\x00", 64);
		$webm = "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x02\x42\x85\x81\x02";

		$this->runAction($editor, 'storeBatch', [], [
			'files' => [
				$this->fakeUpload($mp3, 'song.mp3'),
				$this->fakeUpload($webm, 'clip.webm'),
			],
		]);

		$types = array_column(
			$this->db->table('items')->orderBy('id', 'ASC')->get()->getResultArray(),
			'item_type'
		);

		$this->assertSame(['audio', 'video'], $types);
	}

	public function testBatchFallsBackToUntitledItem(): void
	{
		$editor = $this->createUser('editor');

		$this->runAction($editor, 'storeBatch', [], [
			'files' => [$this->fakeUpload($this->pdfContents(), '__ _.pdf')],
		]);

		$this->assertSame('Untitled Item', $this->latestItem()['title']);
	}

	public function testBatchReportsAFailedFileAndLeavesNoDraftBehind(): void
	{
		$editor = $this->createUser('editor');

		$result = $this->runAction($editor, 'storeBatch', [], [
			'files' => [
				$this->fakeUpload("<?php echo 'x';\n", 'script.php'),
				$this->fakeUpload($this->pdfContents(), 'kept.pdf'),
			],
		]);

		$result->assertOK();
		$result->assertSee('Successful: 1');
		$result->assertSee('script.php');
		$result->assertSee('Failed: File could not be processed.');

		$this->assertSame(1, $this->countItems());
		$this->assertSame('kept', $this->latestItem()['title']);
	}

	public function testBatchWithoutFilesAsksForAtLeastOne(): void
	{
		$editor = $this->createUser('editor');

		$result = $this->runAction($editor, 'storeBatch', [], []);

		$this->assertTrue($result->isRedirect());
		$result->assertSessionHas('errors', ['files' => 'Please select at least one file.']);
	}

	public function testBatchRefusesMoreThanTwentyFiles(): void
	{
		$editor = $this->createUser('editor');
		$files  = [];

		for ($i = 0; $i < 21; $i++) {
			$files[] = $this->fakeUpload($this->pdfContents(), "file-{$i}.pdf");
		}

		$result = $this->runAction($editor, 'storeBatch', [], ['files' => $files]);

		$this->assertTrue($result->isRedirect());
		$result->assertSessionHas('errors', ['files' => 'You can upload a maximum of 20 files per batch.']);
		$this->assertSame(0, $this->countItems());
	}

	public function testBatchAcceptsExactlyTwentyFiles(): void
	{
		$editor = $this->createUser('editor');
		$files  = [];

		for ($i = 0; $i < 20; $i++) {
			$files[] = $this->fakeUpload($this->pdfContents(), "file-{$i}.pdf");
		}

		$this->runAction($editor, 'storeBatch', [], ['files' => $files])->assertSee('Successful: 20');
		$this->assertSame(20, $this->countItems());
	}
}
