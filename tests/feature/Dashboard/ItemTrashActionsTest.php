<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\ItemFeatureFixtures;

/**
 * Characterization tests for ItemController::delete, ::restore and
 * ::forceDelete. They pin the current behaviour before the controller
 * is split up.
 *
 * @internal
 */
final class ItemTrashActionsTest extends CIUnitTestCase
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

	/*
	|--------------------------------------------------------------------------
	| Delete
	|--------------------------------------------------------------------------
	*/

	public function testDeleteSoftDeletesItemAndRedirectsToIndex(): void
	{
		$editor = $this->createUser('editor');
		$owner  = $this->createUser('author');
		$itemId = $this->createItem((int) $owner->id);

		$response = $this->postAs($editor, 'dash/items/' . $itemId . '/delete');

		$this->assertRedirectWithFlash($response, 'success', 'Item deleted.');
		$this->assertSame(url_to('dashboard.items.index'), $response->getRedirectUrl());

		$row = $this->fetchItem($itemId);
		$this->assertNotNull($row, 'Delete must keep the row (soft delete).');
		$this->assertNotNull($row['deleted_at']);
	}

	public function testDeleteOfMissingItemIsNotFound(): void
	{
		$this->assertPostNotFound($this->createUser('editor'), 'dash/items/999999/delete');
	}

	public function testDeleteOfAlreadyTrashedItemIsNotFound(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);
		$this->trashItem($itemId);

		$this->assertPostNotFound($editor, 'dash/items/' . $itemId . '/delete');
	}

	/*
	|--------------------------------------------------------------------------
	| Restore
	|--------------------------------------------------------------------------
	*/

	public function testRestoreClearsDeletedAtAndRedirectsToIndex(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);
		$this->trashItem($itemId);

		$response = $this->postAs($editor, 'dash/items/' . $itemId . '/restore');

		$this->assertRedirectWithFlash($response, 'success', 'Item restored.');
		$this->assertSame(url_to('dashboard.items.index'), $response->getRedirectUrl());
		$this->assertNull($this->fetchItem($itemId)['deleted_at']);
	}

	public function testRestoreOfItemNotInTrashIsNotFound(): void
	{
		$editor = $this->createUser('editor');
		$itemId = $this->createItem((int) $editor->id);

		$this->assertPostNotFound($editor, 'dash/items/' . $itemId . '/restore');
	}

	/*
	|--------------------------------------------------------------------------
	| Force delete
	|--------------------------------------------------------------------------
	*/

	public function testForceDeleteRemovesTrashedItem(): void
	{
		$admin  = $this->createUser('admin');
		$itemId = $this->createItem((int) $admin->id);
		$this->trashItem($itemId);

		$response = $this->postAs($admin, 'dash/items/' . $itemId . '/force-delete');

		$this->assertRedirectWithFlash($response, 'success', 'Item permanently deleted.');
		$this->assertNull($this->fetchItem($itemId));
		$this->assertSame(
			0,
			$this->db->table('item_counters')->where('item_id', $itemId)->countAllResults()
		);
	}

	public function testForceDeleteOfItemNotInTrashKeepsItAndFlashesError(): void
	{
		$admin  = $this->createUser('admin');
		$itemId = $this->createItem((int) $admin->id);

		$response = $this->postAs($admin, 'dash/items/' . $itemId . '/force-delete');

		$this->assertRedirectWithFlash(
			$response,
			'error',
			'Item not found in trash or deletion failed.'
		);
		$this->assertNotNull($this->fetchItem($itemId));
	}
}
