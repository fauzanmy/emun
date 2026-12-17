<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for ItemController::bulk.
 *
 * They pin the current behaviour (input validation, permission map,
 * all-or-nothing selection, publish pre-checks, messages) before the
 * bulk logic is moved out of the controller.
 *
 * @internal
 */
final class ItemBulkActionTest extends CIUnitTestCase
{
	use DatabaseTestTrait;
	use FeatureTestTrait;
	use AuthenticationTesting;
	use ItemFeatureFixtures;

	protected $DBGroup     = 'tests';
	protected $namespace   = null;   // run all migrations (App + Shield)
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

	/**
	 * @param list<int|string> $ids
	 */
	private function bulk(\CodeIgniter\Shield\Entities\User $user, string $action, array $ids): \CodeIgniter\Test\TestResponse
	{
		return $this->postAs($user, 'dash/items/bulk', [
			'action' => $action,
			'items'  => array_map('strval', $ids),
		]);
	}

	/*
	|--------------------------------------------------------------------------
	| Input validation
	|--------------------------------------------------------------------------
	*/

	public function testNoSelectedItemsFlashesError(): void
	{
		$response = $this->postAs($this->createUser('editor'), 'dash/items/bulk', [
			'action' => 'publish',
		]);

		$this->assertRedirectWithFlash($response, 'error', 'No items selected.');
	}

	public function testUnknownActionFlashesError(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$response = $this->bulk($editor, 'explode', [$itemId]);

		$this->assertRedirectWithFlash($response, 'error', 'Invalid bulk action.');
	}

	public function testNonNumericIdFlashesError(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$response = $this->bulk($editor, 'archive', [$itemId, 'abc']);

		$this->assertRedirectWithFlash($response, 'error', 'Invalid item selection.');
		$this->assertSame('draft', $this->fetchItem($itemId)['status']);
	}

	public function testActionWithoutItsPermissionIsNotFound(): void
	{
		// Editors have items.bulk but not items.force_delete.
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);
		$this->trashItem($itemId);

		$this->assertPostNotFound($editor, 'dash/items/bulk', [
			'action' => 'force_delete',
			'items'  => [(string) $itemId],
		]);
		$this->assertNotNull($this->fetchItem($itemId));
	}

	public function testUnavailableItemRejectsWholeSelection(): void
	{
		$editor  = $this->createUser('editor');
		$active  = $this->createItem((int) $editor->id);
		$trashed = $this->createItem((int) $editor->id);
		$this->trashItem($trashed);

		// "archive" works on non-trashed items only.
		$response = $this->bulk($editor, 'archive', [$active, $trashed]);

		$this->assertRedirectWithFlash(
			$response,
			'error',
			'One or more selected items are unavailable.'
		);
		$this->assertSame('draft', $this->fetchItem($active)['status']);
	}

	public function testDuplicateIdsAreCollapsed(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$response = $this->bulk($editor, 'archive', [$itemId, $itemId]);

		$this->assertRedirectWithFlash($response, 'success', 'Items archived.');
		$this->assertSame('archived', $this->fetchItem($itemId)['status']);
	}

	/*
	|--------------------------------------------------------------------------
	| Actions
	|--------------------------------------------------------------------------
	*/

	public function testPublishSetsStatusWhenItemsHaveCollections(): void
	{
		$editor       = $this->createUser('editor');
		$collectionId = $this->createCollection((int) $editor->id);
		$first        = $this->createItem((int) $editor->id, ['collection_id' => $collectionId]);
		$second       = $this->createItem((int) $editor->id, ['collection_id' => $collectionId]);

		$response = $this->bulk($editor, 'publish', [$first, $second]);

		$this->assertRedirectWithFlash($response, 'success', 'Items published.');
		$this->assertSame('published', $this->fetchItem($first)['status']);
		$this->assertSame('published', $this->fetchItem($second)['status']);
	}

	public function testPublishIsRejectedWhenAnyItemHasNoCollection(): void
	{
		$editor       = $this->createUser('editor');
		$collectionId = $this->createCollection((int) $editor->id);
		$valid        = $this->createItem((int) $editor->id, ['collection_id' => $collectionId]);
		$invalid      = $this->createItem((int) $editor->id);

		$response = $this->bulk($editor, 'publish', [$valid, $invalid]);

		$this->assertRedirectWithFlash(
			$response,
			'error',
			'Item #' . $invalid . ' has no valid collection and cannot be published.'
		);
		$this->assertSame('draft', $this->fetchItem($valid)['status']);
	}

	public function testArchiveSetsStatus(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id, ['status' => 'published']);

		$response = $this->bulk($editor, 'archive', [$itemId]);

		$this->assertRedirectWithFlash($response, 'success', 'Items archived.');
		$this->assertSame('archived', $this->fetchItem($itemId)['status']);
	}

	public function testDeleteSoftDeletesItems(): void
	{
		$editor = $this->createUser('editor');
		$first  = $this->createItem((int) $editor->id);
		$second = $this->createItem((int) $editor->id);

		$response = $this->bulk($editor, 'delete', [$first, $second]);

		$this->assertRedirectWithFlash($response, 'success', 'Items deleted.');
		$this->assertNotNull($this->fetchItem($first)['deleted_at']);
		$this->assertNotNull($this->fetchItem($second)['deleted_at']);
	}

	public function testRestoreBringsBackTrashedItems(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);
		$this->trashItem($itemId);

		$response = $this->bulk($editor, 'restore', [$itemId]);

		$this->assertRedirectWithFlash($response, 'success', 'Items restored.');
		$this->assertNull($this->fetchItem($itemId)['deleted_at']);
	}

	public function testRestoreRejectsItemsNotInTrash(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$response = $this->bulk($editor, 'restore', [$itemId]);

		$this->assertRedirectWithFlash(
			$response,
			'error',
			'One or more selected items are unavailable.'
		);
	}

	public function testForceDeletePurgesTrashedItemsAndReportsCount(): void
	{
		$admin  = $this->createUser('admin');
		$first  = $this->createItem((int) $admin->id);
		$second = $this->createItem((int) $admin->id);
		$this->trashItem($first);
		$this->trashItem($second);

		$response = $this->bulk($admin, 'force_delete', [$first, $second]);

		$this->assertRedirectWithFlash($response, 'success', '2 item(s) permanently deleted.');
		$this->assertNull($this->fetchItem($first));
		$this->assertNull($this->fetchItem($second));
	}

	/*
	|--------------------------------------------------------------------------
	| Access scope
	|--------------------------------------------------------------------------
	*/

	public function testUserWithoutViewAllCannotTouchOtherUsersItems(): void
	{
		// No built-in role has items.bulk without items.view.all, so this
		// grants items.bulk and items.delete to an author for this test.
		$owner  = $this->createUser('author');
		$author = $this->createUser('author');
		$author->addPermission('items.bulk', 'items.delete');

		$ownItem   = $this->createItem((int) $author->id);
		$otherItem = $this->createItem((int) $owner->id);

		$response = $this->bulk($author, 'delete', [$ownItem, $otherItem]);

		$this->assertRedirectWithFlash(
			$response,
			'error',
			'One or more selected items are unavailable.'
		);
		$this->assertNull($this->fetchItem($otherItem)['deleted_at']);

		$response = $this->bulk($author, 'delete', [$ownItem]);

		$this->assertRedirectWithFlash($response, 'success', 'Items deleted.');
		$this->assertNotNull($this->fetchItem($ownItem)['deleted_at']);
	}
}
