<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Files;

use App\Libraries\Files\FileAccessService;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActsAsUser;

/**
 * @internal
 */
final class FileAccessServiceTest extends CIUnitTestCase
{
	use ActsAsUser;

	private FileAccessService $service;

	protected function setUp(): void
	{
		parent::setUp();

		helper('auth');

		$this->service = new FileAccessService();
	}

	protected function tearDown(): void
	{
		Services::reset(true);

		parent::tearDown();
	}

	/**
	 * @param array<string, mixed> $override
	 *
	 * @return array<string, mixed>
	 */
	private function file(array $override = []): array
	{
		return array_merge([
			'kind'   => 'original',
			'access' => 'public',
		], $override);
	}

	/**
	 * @param array<string, mixed> $override
	 *
	 * @return array<string, mixed>
	 */
	private function item(array $override = []): array
	{
		return array_merge([
			'status'     => 'published',
			'deleted_at' => null,
			'owner_id'   => 10,
		], $override);
	}

	/**
	 * @param array<string, mixed> $override
	 *
	 * @return array<string, mixed>
	 */
	private function collection(array $override = []): array
	{
		return array_merge([
			'visibility' => 'public',
			'deleted_at' => null,
		], $override);
	}

	/*
	|--------------------------------------------------------------------------
	| decidePublic: gates (apply to everyone, including superusers)
	|--------------------------------------------------------------------------
	*/

	/**
	 * @return iterable<string, array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>}>
	 */
	public static function provideClosedGates(): iterable
	{
		yield 'thumbnail kind is not governed here' => [['kind' => 'thumbnail'], [], []];
		yield 'item draft'                          => [[], ['status' => 'draft'], []];
		yield 'item archived'                       => [[], ['status' => 'archived'], []];
		yield 'item soft-deleted'                   => [[], ['deleted_at' => '2026-01-01 00:00:00'], []];
		yield 'collection private'                 => [[], [], ['visibility' => 'private']];
		yield 'collection soft-deleted'             => [[], [], ['deleted_at' => '2026-01-01 00:00:00']];
	}

	/**
	 * @param array<string, mixed> $file
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $collection
	 */
	#[DataProvider('provideClosedGates')]
	public function testClosedGatesDenyGuest(array $file, array $item, array $collection): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file($file),
				$this->item($item),
				$this->collection($collection)
			)
		);
	}

	/**
	 * @param array<string, mixed> $file
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $collection
	 */
	#[DataProvider('provideClosedGates')]
	public function testClosedGatesDenyEvenPrivilegedUser(array $file, array $item, array $collection): void
	{
		$this->actAs(['files.access.private', 'items.view.all']);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file($file + ['access' => 'private']),
				$this->item($item),
				$this->collection($collection)
			)
		);
	}

	public function testInternalCollectionDeniesGuest(): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic($this->file(), $this->item(), $this->collection(['visibility' => 'internal']))
		);
	}

	public function testInternalCollectionAllowsAnySignedInUser(): void
	{
		$this->actAs([]);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decidePublic($this->file(), $this->item(), $this->collection(['visibility' => 'internal']))
		);
	}

	public function testPrivateFileInInternalCollectionStillNeedsPermission(): void
	{
		$this->actAs([]);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(),
				$this->collection(['visibility' => 'internal'])
			)
		);
	}

	/*
	|--------------------------------------------------------------------------
	| decidePublic: file access levels
	|--------------------------------------------------------------------------
	*/

	public function testPublicFileInPublicCollectionAllowsGuest(): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decidePublic($this->file(), $this->item(), $this->collection())
		);
	}

	public function testAttachmentKindIsGovernedLikeOriginal(): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decidePublic(
				$this->file(['kind' => 'attachment']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testAuthenticatedFileRequiresLoginForGuest(): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::LOGIN_REQUIRED,
			$this->service->decidePublic(
				$this->file(['access' => 'authenticated']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testAuthenticatedFileAllowsAnyLoggedInUser(): void
	{
		$this->actAs([]);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decidePublic(
				$this->file(['access' => 'authenticated']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testPrivateFileRequiresLoginForGuest(): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::LOGIN_REQUIRED,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testPrivateFileDeniedWithoutFilePermission(): void
	{
		$this->actAs(['items.view.all']);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testPrivateFileDeniedWithFilePermissionButNoItemRights(): void
	{
		$this->actAs(['files.access.private']);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testPrivateFileAllowedWithViewAll(): void
	{
		$this->actAs(['files.access.private', 'items.view.all']);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testPrivateFileAllowedForOwnerWithViewOwn(): void
	{
		$this->actAs(['files.access.private', 'items.view.own'], 10);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(['owner_id' => 10]),
				$this->collection()
			)
		);
	}

	public function testPrivateFileDeniedForNonOwnerWithViewOwn(): void
	{
		$this->actAs(['files.access.private', 'items.view.own'], 99);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file(['access' => 'private']),
				$this->item(['owner_id' => 10]),
				$this->collection()
			)
		);
	}

	/*
	|--------------------------------------------------------------------------
	| Fail-closed behaviour
	|--------------------------------------------------------------------------
	*/

	public function testUnknownAccessValueIsTreatedAsPrivate(): void
	{
		$this->actAs(null);

		$this->assertSame(
			FileAccessService::LOGIN_REQUIRED,
			$this->service->decidePublic(
				$this->file(['access' => 'something-else']),
				$this->item(),
				$this->collection()
			)
		);

		$this->actAs(['items.view.all']);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decidePublic(
				$this->file(['access' => 'something-else']),
				$this->item(),
				$this->collection()
			)
		);
	}

	public function testMissingAccessKeyIsTreatedAsPrivate(): void
	{
		$this->actAs(null);

		$file = ['kind' => 'original'];

		$this->assertSame(
			FileAccessService::LOGIN_REQUIRED,
			$this->service->decidePublic($file, $this->item(), $this->collection())
		);
	}

	/*
	|--------------------------------------------------------------------------
	| decideDashboard
	|--------------------------------------------------------------------------
	*/

	public function testDashboardAllowsThumbnailsRegardlessOfAccess(): void
	{
		$this->actAs([]);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decideDashboard(
				$this->file(['kind' => 'thumbnail', 'access' => 'private'])
			)
		);
	}

	public function testDashboardAllowsNonPrivateFiles(): void
	{
		$this->actAs([]);

		foreach (['public', 'authenticated'] as $access) {
			$this->assertSame(
				FileAccessService::ALLOW,
				$this->service->decideDashboard($this->file(['access' => $access]))
			);
		}
	}

	public function testDashboardDeniesPrivateFileWithoutPermission(): void
	{
		$this->actAs(['files.manage.all']);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decideDashboard($this->file(['access' => 'private']))
		);
	}

	public function testDashboardAllowsPrivateFileWithPermission(): void
	{
		$this->actAs(['files.access.private']);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decideDashboard($this->file(['access' => 'private']))
		);
	}

	/*
	|--------------------------------------------------------------------------
	| decideDashboardDelete
	|--------------------------------------------------------------------------
	*/

	public function testDeleteAllowsTheItemOwnerWithoutPrivateAccess(): void
	{
		$this->actAs(['files.manage.all'], 10);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decideDashboardDelete($this->file(['access' => 'private']), $this->item(['owner_id' => 10]))
		);
	}

	public function testDeleteDeniesAnotherOwnersPrivateFileWithoutPrivateAccess(): void
	{
		$this->actAs(['files.manage.all'], 20);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decideDashboardDelete($this->file(['access' => 'private']), $this->item(['owner_id' => 10]))
		);
	}

	public function testDeleteAllowsAnotherOwnersPrivateFileWithPrivateAccess(): void
	{
		$this->actAs(['files.manage.all', 'files.access.private'], 20);

		$this->assertSame(
			FileAccessService::ALLOW,
			$this->service->decideDashboardDelete($this->file(['access' => 'private']), $this->item(['owner_id' => 10]))
		);
	}

	public function testDeleteAllowsAnotherOwnersNonPrivateFilesAndThumbnails(): void
	{
		$this->actAs(['files.manage.all'], 20);
		$item = $this->item(['owner_id' => 10]);

		foreach ([
			$this->file(['access' => 'public']),
			$this->file(['access' => 'authenticated']),
			$this->file(['kind' => 'thumbnail', 'access' => 'private']),
		] as $file) {
			$this->assertSame(FileAccessService::ALLOW, $this->service->decideDashboardDelete($file, $item));
		}
	}

	public function testDeleteTreatsAnUnknownAccessValueAsPrivate(): void
	{
		$this->actAs(['files.manage.all'], 20);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decideDashboardDelete($this->file(['access' => 'secret']), $this->item(['owner_id' => 10]))
		);
	}

	public function testDeleteNeverMatchesAMissingOwner(): void
	{
		// A user id of 0 must not count as owning an item without owner.
		$this->actAs(['files.manage.all'], 0);

		$this->assertSame(
			FileAccessService::DENY,
			$this->service->decideDashboardDelete($this->file(['access' => 'private']), $this->item(['owner_id' => 0]))
		);
	}
}
