<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\FileFeatureFixtures;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for Dashboard\FileController over HTTP.
 *
 * They pin access rules (404 / 403 / lock redirect), edit, update,
 * delete, view and download before the controller is split up. Upload
 * success paths need a valid uploaded file and live in
 * FileUploadActionsTest.
 *
 * @internal
 */
final class FileControllerTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;
	use FileFeatureFixtures;

	private const LOCKED_MESSAGE    = 'This item is locked. Files can only be changed by a manager.';
	private const THUMBNAIL_MESSAGE = 'A thumbnail is managed from the item form. Change or remove it there.';
	private const DENIED_BODY       = 'You do not have permission to access this file.';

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
		$this->tearDownFileFixtures();
		$this->tearDownItemFixtures();
		parent::tearDown();
	}

	/*
	|--------------------------------------------------------------------------
	| Index and create
	|--------------------------------------------------------------------------
	*/

	public function testOwnerSeesTheFilesOfTheirItem(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id, ['title' => 'Owned item']);
		$this->createFile($itemId);

		$response = $this->actingAs($author)->get("dash/items/{$itemId}/files");

		$response->assertOK();
		$response->assertSee('Owned item');
	}

	public function testOwnScopeCannotSeeTheFilesOfAnotherOwner(): void
	{
		$owner  = $this->createUser('author');
		$other  = $this->createUser('author');
		$itemId = $this->createItem($owner->id);

		$this->assertGetNotFound($other, "dash/items/{$itemId}/files");
		$this->assertGetNotFound($other, "dash/items/{$itemId}/files/create");
	}

	public function testAllScopeSeesTheFilesOfAnyItem(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$itemId = $this->createItem($owner->id);

		$this->actingAs($editor)->get("dash/items/{$itemId}/files")->assertOK();
	}

	public function testMissingOrTrashedItemIsNotFound(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem($editor->id);
		$this->trashItem($itemId);

		$this->assertGetNotFound($editor, 'dash/items/999999/files');
		$this->assertGetNotFound($editor, "dash/items/{$itemId}/files");
	}

	public function testCreateFormOnALockedItemRedirectsTheOwner(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id, ['is_locked' => true]);

		$response = $this->actingAs($author)->get("dash/items/{$itemId}/files/create");

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::LOCKED_MESSAGE);
	}

	public function testCreateFormOnALockedItemOpensForTheAllScope(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$itemId = $this->createItem($owner->id, ['is_locked' => true]);

		$this->actingAs($editor)->get("dash/items/{$itemId}/files/create")->assertOK();
	}

	/*
	|--------------------------------------------------------------------------
	| Store (failures only; success paths need a real upload)
	|--------------------------------------------------------------------------
	*/

	public function testStoreWithoutAFileFailsValidation(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$response = $this->postAs($author, "dash/items/{$itemId}/files", ['kind' => 'original']);

		$this->assertTrue($response->isRedirect());
		$errors = session('errors');
		$this->assertIsArray($errors);
		$this->assertArrayHasKey('file', $errors);
		$this->assertSame([], $this->itemFiles($itemId));
	}

	public function testStoreWithAnUnknownKindFailsValidation(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);

		$response = $this->postAs($author, "dash/items/{$itemId}/files", ['kind' => 'cover']);

		$this->assertTrue($response->isRedirect());
		$errors = session('errors');
		$this->assertIsArray($errors);
		$this->assertArrayHasKey('kind', $errors);
	}

	public function testStoreOnALockedItemRedirectsBeforeValidation(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id, ['is_locked' => true]);

		$response = $this->postAs($author, "dash/items/{$itemId}/files", ['kind' => 'cover']);

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::LOCKED_MESSAGE);
		$this->assertNull(session('errors'));
	}

	public function testStoreForAnotherOwnersItemIsNotFound(): void
	{
		$owner  = $this->createUser('author');
		$other  = $this->createUser('author');
		$itemId = $this->createItem($owner->id);

		$this->assertPostNotFound($other, "dash/items/{$itemId}/files", ['kind' => 'original']);
	}

	/*
	|--------------------------------------------------------------------------
	| Batch upload (failures and permission)
	|--------------------------------------------------------------------------
	*/

	public function testBatchFormOpensWithThePermission(): void
	{
		$editor = $this->createUser('editor');

		$this->actingAs($editor)->get('dash/items/upload')->assertOK();
	}

	public function testBatchWithoutThePermissionIsRefusedByTheFilter(): void
	{
		$author = $this->createUser('author');

		$response = $this->postAs($author, 'dash/items/upload');

		$this->assertTrue($response->isRedirect());
		$this->assertSame(0, $this->countItems());
	}

	public function testBatchWithoutFilesAsksForAtLeastOne(): void
	{
		$editor = $this->createUser('editor');

		$response = $this->postAs($editor, 'dash/items/upload');

		$this->assertTrue($response->isRedirect());
		$response->assertSessionHas('errors', ['files' => 'Please select at least one file.']);
		$this->assertSame(0, $this->countItems());
	}

	/*
	|--------------------------------------------------------------------------
	| Edit and update
	|--------------------------------------------------------------------------
	*/

	public function testEditFormOpensForTheOwner(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId);

		$this->actingAs($author)->get("dash/files/{$fileId}/edit")->assertOK();
	}

	public function testEditOfAnotherOwnersFileIsNotFound(): void
	{
		$owner  = $this->createUser('author');
		$other  = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($owner->id));

		$this->assertGetNotFound($other, "dash/files/{$fileId}/edit");
		$this->assertGetNotFound($other, 'dash/files/999999/edit');
	}

	public function testEditOfAPrivateFileWithoutPrivateAccessIsForbidden(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$fileId = $this->createFile($this->createItem($owner->id), ['access' => 'private']);

		$response = $this->actingAs($editor)->get("dash/files/{$fileId}/edit");

		$response->assertStatus(403);
		$this->assertSame(self::DENIED_BODY, $response->response()->getBody());
	}

	public function testEditOnALockedItemRedirectsTheOwner(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id, ['is_locked' => true]);
		$fileId = $this->createFile($itemId);

		$response = $this->actingAs($author)->get("dash/files/{$fileId}/edit");

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::LOCKED_MESSAGE);
	}

	public function testEditOfAThumbnailRowRedirectsToTheItemForm(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId, ['kind' => 'thumbnail']);

		$response = $this->actingAs($author)->get("dash/files/{$fileId}/edit");

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::THUMBNAIL_MESSAGE);
	}

	public function testUpdateChangesKindAccessAndMovesThePrimaryFlag(): void
	{
		$author   = $this->createUser('author');
		$itemId   = $this->createItem($author->id);
		$previous = $this->createFile($itemId, ['kind' => 'original', 'is_primary' => true]);
		$fileId   = $this->createFile($itemId, ['kind' => 'attachment', 'access' => 'public']);

		$response = $this->postAs($author, "dash/files/{$fileId}", [
			'kind'       => 'original',
			'is_primary' => '1',
			'access'     => 'authenticated',
		]);

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('success', 'File updated successfully.');

		$file = $this->fetchFile($fileId);
		$this->assertSame('original', $file['kind']);
		$this->assertSame('authenticated', $file['access']);
		$this->assertTrue($this->flagSet($file['is_primary']));
		$this->assertFalse($this->flagSet($this->fetchFile($previous)['is_primary']));
	}

	public function testUpdateWithoutAccessKeepsTheCurrentAccess(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId, ['kind' => 'original', 'access' => 'private']);

		$this->postAs($author, "dash/files/{$fileId}", ['kind' => 'attachment']);

		$file = $this->fetchFile($fileId);
		$this->assertSame('attachment', $file['kind']);
		$this->assertSame('private', $file['access']);
	}

	public function testUpdateNeverMarksAnAttachmentAsPrimary(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId, ['kind' => 'original', 'is_primary' => true]);

		$this->postAs($author, "dash/files/{$fileId}", ['kind' => 'attachment', 'is_primary' => '1']);

		$this->assertFalse($this->flagSet($this->fetchFile($fileId)['is_primary']));
	}

	public function testUpdateToThumbnailKindFailsValidation(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId);

		$response = $this->postAs($author, "dash/files/{$fileId}", ['kind' => 'thumbnail']);

		$this->assertTrue($response->isRedirect());
		$errors = session('errors');
		$this->assertIsArray($errors);
		$this->assertArrayHasKey('kind', $errors);
		$this->assertSame('attachment', $this->fetchFile($fileId)['kind']);
	}

	public function testUpdateOfAThumbnailRowRedirectsToTheItemForm(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId, ['kind' => 'thumbnail']);

		$response = $this->postAs($author, "dash/files/{$fileId}", ['kind' => 'original']);

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::THUMBNAIL_MESSAGE);
		$this->assertSame('thumbnail', $this->fetchFile($fileId)['kind']);
	}

	public function testUpdateOnALockedItemRedirectsTheOwner(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id, ['is_locked' => true]);
		$fileId = $this->createFile($itemId);

		$response = $this->postAs($author, "dash/files/{$fileId}", ['kind' => 'original']);

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::LOCKED_MESSAGE);
		$this->assertSame('attachment', $this->fetchFile($fileId)['kind']);
	}

	public function testUpdateOfAPrivateFileWithoutPrivateAccessIsForbidden(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$fileId = $this->createFile($this->createItem($owner->id), ['access' => 'private']);

		$response = $this->postAs($editor, "dash/files/{$fileId}", ['kind' => 'original']);

		$response->assertStatus(403);
		$this->assertSame('attachment', $this->fetchFile($fileId)['kind']);
	}

	public function testUpdateOfAnotherOwnersFileIsNotFound(): void
	{
		$owner  = $this->createUser('author');
		$other  = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($owner->id));

		$this->assertPostNotFound($other, "dash/files/{$fileId}", ['kind' => 'original']);
		$this->assertSame('attachment', $this->fetchFile($fileId)['kind']);
	}

	/*
	|--------------------------------------------------------------------------
	| Delete
	|--------------------------------------------------------------------------
	*/

	public function testDeleteRemovesTheRecordAndItsObject(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId);
		$path   = $this->fetchFile($fileId)['path'];

		$response = $this->postAs($author, "dash/files/{$fileId}/delete");

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('success', 'File deleted successfully.');
		$this->assertNull($this->fetchFile($fileId));
		$this->assertFalse($this->objectExists($path));
	}

	public function testDeleteKeepsAnObjectStillUsedByAnotherRecord(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id);
		$fileId = $this->createFile($itemId);
		$path   = $this->fetchFile($fileId)['path'];
		$copyId = $this->createFile($itemId, ['path' => $path], null);

		$this->postAs($author, "dash/files/{$fileId}/delete");

		$this->assertNull($this->fetchFile($fileId));
		$this->assertNotNull($this->fetchFile($copyId));
		$this->assertTrue($this->objectExists($path));
	}

	public function testDeleteOnALockedItemRedirectsTheOwner(): void
	{
		$author = $this->createUser('author');
		$itemId = $this->createItem($author->id, ['is_locked' => true]);
		$fileId = $this->createFile($itemId);

		$response = $this->postAs($author, "dash/files/{$fileId}/delete");

		$this->assertRedirectToRoute($response, 'dashboard.files.index', $itemId);
		$response->assertSessionHas('error', self::LOCKED_MESSAGE);
		$this->assertNotNull($this->fetchFile($fileId));
	}

	public function testDeleteOnALockedItemWorksForTheAllScope(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$itemId = $this->createItem($owner->id, ['is_locked' => true]);
		$fileId = $this->createFile($itemId);

		$response = $this->postAs($editor, "dash/files/{$fileId}/delete");

		$response->assertSessionHas('success', 'File deleted successfully.');
		$this->assertNull($this->fetchFile($fileId));
	}

	public function testOwnerDeletesTheirPrivateFileWithoutPrivateAccess(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem($editor->id);
		$fileId = $this->createFile($itemId, ['access' => 'private']);

		$response = $this->postAs($editor, "dash/files/{$fileId}/delete");

		$response->assertSessionHas('success', 'File deleted successfully.');
		$this->assertNull($this->fetchFile($fileId));
	}

	public function testAnotherOwnersPrivateFileCannotBeDeletedWithoutPrivateAccess(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$fileId = $this->createFile($this->createItem($owner->id), ['access' => 'private']);
		$path   = $this->fetchFile($fileId)['path'];

		$response = $this->postAs($editor, "dash/files/{$fileId}/delete");

		$response->assertStatus(403);
		$this->assertSame(self::DENIED_BODY, $response->response()->getBody());
		$this->assertNotNull($this->fetchFile($fileId));
		$this->assertTrue($this->objectExists($path));
	}

	public function testAnotherOwnersPrivateFileCanBeDeletedWithPrivateAccess(): void
	{
		$owner  = $this->createUser('author');
		$admin  = $this->createUser('admin');
		$fileId = $this->createFile($this->createItem($owner->id), ['access' => 'private']);

		$response = $this->postAs($admin, "dash/files/{$fileId}/delete");

		$response->assertSessionHas('success', 'File deleted successfully.');
		$this->assertNull($this->fetchFile($fileId));
	}

	public function testAnotherOwnersPublicFileCanStillBeDeletedByTheAllScope(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$fileId = $this->createFile($this->createItem($owner->id), ['access' => 'public']);

		$this->postAs($editor, "dash/files/{$fileId}/delete");

		$this->assertNull($this->fetchFile($fileId));
	}

	public function testDeleteOfAnotherOwnersFileIsNotFound(): void
	{
		$owner  = $this->createUser('author');
		$other  = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($owner->id));

		$this->assertPostNotFound($other, "dash/files/{$fileId}/delete");
		$this->assertPostNotFound($other, 'dash/files/999999/delete');
		$this->assertNotNull($this->fetchFile($fileId));
	}

	/*
	|--------------------------------------------------------------------------
	| View and download (local disk)
	|--------------------------------------------------------------------------
	*/

	public function testViewShowsAPdfInline(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id), [
			'original_name' => "dir\\annual\x07 report.pdf",
		], $this->pdfContents());

		$response = $this->actingAs($author)->get("dash/files/{$fileId}/view");

		$sent = $this->sentFile($response);
		$this->assertStringStartsWith('application/pdf', $sent->getHeaderLine('Content-Type'));
		$this->assertStringStartsWith('inline', $sent->getHeaderLine('Content-Disposition'));
		$this->assertStringContainsString('annual report.pdf', $sent->getHeaderLine('Content-Disposition'));
		$this->assertSame('nosniff', $sent->getHeaderLine('X-Content-Type-Options'));
	}

	public function testViewSendsOtherTypesAsAnAttachment(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id), [
			'original_name' => 'notes.txt',
			'mime_type'     => 'text/plain',
			'extension'     => 'txt',
		], "plain text\n");

		$response = $this->actingAs($author)->get("dash/files/{$fileId}/view");

		$sent = $this->sentFile($response);
		$this->assertStringStartsWith('attachment', $sent->getHeaderLine('Content-Disposition'));
		$this->assertSame('nosniff', $sent->getHeaderLine('X-Content-Type-Options'));
	}

	public function testViewUsesTheDetectedTypeNotTheStoredOne(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id), [
			'original_name' => 'fake.pdf',
			'mime_type'     => 'application/pdf',
		], "not really a pdf\n");

		$sent = $this->sentFile($this->actingAs($author)->get("dash/files/{$fileId}/view"));

		$this->assertStringStartsWith('attachment', $sent->getHeaderLine('Content-Disposition'));
	}

	public function testDownloadAlwaysSendsAnAttachment(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id), [], $this->pdfContents());

		$response = $this->actingAs($author)->get("dash/files/{$fileId}/download");

		$sent = $this->sentFile($response);
		$this->assertStringStartsWith('attachment', $sent->getHeaderLine('Content-Disposition'));
		$this->assertStringContainsString('report.pdf', $sent->getHeaderLine('Content-Disposition'));
		$this->assertSame('nosniff', $sent->getHeaderLine('X-Content-Type-Options'));
	}

	public function testViewAndDownloadOfAMissingObjectAreNotFound(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id), [], null);

		$this->assertGetNotFound($author, "dash/files/{$fileId}/view");
		$this->assertGetNotFound($author, "dash/files/{$fileId}/download");
	}

	public function testPrivateFileIsForbiddenWithoutPrivateAccess(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$fileId = $this->createFile($this->createItem($owner->id), ['access' => 'private']);

		foreach (['view', 'download'] as $action) {
			$response = $this->actingAs($editor)->get("dash/files/{$fileId}/{$action}");

			$response->assertStatus(403);
			$this->assertSame(self::DENIED_BODY, $response->response()->getBody());
		}
	}

	public function testPrivateFileOpensWithPrivateAccess(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id), ['access' => 'private'], $this->pdfContents());

		$this->sentFile($this->actingAs($author)->get("dash/files/{$fileId}/view"));
		$this->sentFile($this->actingAs($author)->get("dash/files/{$fileId}/download"));
	}

	public function testPrivateThumbnailRowIsNotRestricted(): void
	{
		$owner  = $this->createUser('author');
		$editor = $this->createUser('editor');
		$fileId = $this->createFile($this->createItem($owner->id), [
			'kind'   => 'thumbnail',
			'access' => 'private',
		], $this->pdfContents());

		$this->sentFile($this->actingAs($editor)->get("dash/files/{$fileId}/download"));
	}

	public function testViewOfLockedItemFileStaysOpenForTheOwner(): void
	{
		$author = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($author->id, ['is_locked' => true]), [], $this->pdfContents());

		$this->sentFile($this->actingAs($author)->get("dash/files/{$fileId}/view"));
	}

	public function testViewOfAnotherOwnersFileIsNotFound(): void
	{
		$owner  = $this->createUser('author');
		$other  = $this->createUser('author');
		$fileId = $this->createFile($this->createItem($owner->id));

		$this->assertGetNotFound($other, "dash/files/{$fileId}/view");
		$this->assertGetNotFound($other, "dash/files/{$fileId}/download");
	}
}
