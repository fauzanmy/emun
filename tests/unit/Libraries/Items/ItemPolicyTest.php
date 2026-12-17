<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Items;

use App\Libraries\Items\ItemPolicy;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ActsAsUser;

/**
 * @internal
 */
final class ItemPolicyTest extends CIUnitTestCase
{
	use ActsAsUser;

	private ItemPolicy $policy;

	protected function setUp(): void
	{
		parent::setUp();

		helper('auth');

		$this->policy = new ItemPolicy();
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
	private function item(array $override = []): array
	{
		return array_merge([
			'owner_id'  => 10,
			'is_locked' => 0,
		], $override);
	}

	/*
	|--------------------------------------------------------------------------
	| canView
	|--------------------------------------------------------------------------
	*/

	public function testViewAllSeesAnyItem(): void
	{
		$this->actAs(['items.view.all'], 99);

		$this->assertTrue($this->policy->canView($this->item()));
	}

	public function testViewOwnSeesOnlyOwnItems(): void
	{
		$this->actAs(['items.view.own'], 10);
		$this->assertTrue($this->policy->canView($this->item()));

		$this->actAs(['items.view.own'], 99);
		$this->assertFalse($this->policy->canView($this->item()));
	}

	public function testOwnerWithoutViewPermissionSeesNothing(): void
	{
		$this->actAs([], 10);

		$this->assertFalse($this->policy->canView($this->item()));
	}

	/*
	|--------------------------------------------------------------------------
	| canEdit / canManageFiles (same scope + lock rules)
	|--------------------------------------------------------------------------
	*/

	/**
	 * @return iterable<string, array{0: string, 1: string, 2: string}>
	 */
	public static function provideWriteScopes(): iterable
	{
		yield 'items'  => ['canEdit', 'items.edit.all', 'items.edit.own'];
		yield 'files'  => ['canManageFiles', 'files.manage.all', 'files.manage.own'];
	}

	#[DataProvider('provideWriteScopes')]
	public function testManagerIsNotBoundByLock(string $method, string $all, string $own): void
	{
		$this->actAs([$all], 99);

		$this->assertTrue(
			$this->policy->{$method}($this->item(['is_locked' => 1]))
		);
	}

	#[DataProvider('provideWriteScopes')]
	public function testOwnerCanWriteUnlockedItem(string $method, string $all, string $own): void
	{
		$this->actAs([$own], 10);

		$this->assertTrue($this->policy->{$method}($this->item()));
	}

	#[DataProvider('provideWriteScopes')]
	public function testOwnerBlockedByLockUnlessIgnored(string $method, string $all, string $own): void
	{
		$this->actAs([$own], 10);

		$locked = $this->item(['is_locked' => 1]);

		$this->assertFalse($this->policy->{$method}($locked));
		$this->assertTrue($this->policy->{$method}($locked, true));
	}

	#[DataProvider('provideWriteScopes')]
	public function testNonOwnerIsDeniedEvenWhenIgnoringLock(string $method, string $all, string $own): void
	{
		$this->actAs([$own], 99);

		$this->assertFalse($this->policy->{$method}($this->item(), true));
	}

	#[DataProvider('provideWriteScopes')]
	public function testOwnerWithoutWritePermissionIsDenied(string $method, string $all, string $own): void
	{
		$this->actAs(['items.view.own'], 10);

		$this->assertFalse($this->policy->{$method}($this->item(), true));
	}

	/*
	|--------------------------------------------------------------------------
	| canLock
	|--------------------------------------------------------------------------
	*/

	public function testCanLockRequiresLockPermission(): void
	{
		$this->actAs(['items.lock']);
		$this->assertTrue($this->policy->canLock());

		$this->actAs(['items.edit.all']);
		$this->assertFalse($this->policy->canLock());
	}

	/*
	|--------------------------------------------------------------------------
	| isLocked (driver-safe boolean)
	|--------------------------------------------------------------------------
	*/

	/**
	 * @return iterable<string, array{0: mixed, 1: bool}>
	 */
	public static function provideLockValues(): iterable
	{
		yield 'bool true'    => [true, true];
		yield 'int 1'        => [1, true];
		yield 'string 1'     => ['1', true];
		yield 'pgsql t'      => ['t', true];
		yield 'string true'  => ['true', true];
		yield 'bool false'   => [false, false];
		yield 'int 0'        => [0, false];
		yield 'string 0'     => ['0', false];
		yield 'pgsql f'      => ['f', false];
		yield 'string false' => ['false', false];
		yield 'null'         => [null, false];
		yield 'empty string' => ['', false];
	}

	#[DataProvider('provideLockValues')]
	public function testIsLockedReadsDriverValues(mixed $value, bool $expected): void
	{
		$this->assertSame(
			$expected,
			$this->policy->isLocked(['is_locked' => $value])
		);
	}

	public function testIsLockedDefaultsToFalseWhenKeyMissing(): void
	{
		$this->assertFalse($this->policy->isLocked([]));
	}

	/*
	|--------------------------------------------------------------------------
	| scopeViewable
	|--------------------------------------------------------------------------
	*/

	public function testScopeViewableLeavesQueryOpenForViewAll(): void
	{
		$this->actAs(['items.view.all', 'items.view.own'], 99);

		$builder = $this->createMock(BaseBuilder::class);
		$builder->expects($this->never())->method('where');

		$this->assertTrue($this->policy->scopeViewable($builder));
	}

	public function testScopeViewableLimitsViewOwnToOwner(): void
	{
		$this->actAs(['items.view.own'], 10);

		$builder = $this->createMock(BaseBuilder::class);
		$builder->expects($this->once())
			->method('where')
			->with('items.owner_id', 10)
			->willReturnSelf();

		$this->assertTrue($this->policy->scopeViewable($builder, 'items.owner_id'));
	}

	public function testScopeViewableRefusesWithoutViewPermission(): void
	{
		$this->actAs([], 10);

		$builder = $this->createMock(BaseBuilder::class);
		$builder->expects($this->never())->method('where');

		$this->assertFalse($this->policy->scopeViewable($builder));
	}

	/*
	|--------------------------------------------------------------------------
	| authorize / authorizeView
	|--------------------------------------------------------------------------
	*/

	public function testAuthorizePassesWithPermission(): void
	{
		$this->actAs(['items.delete'], 10);

		$this->policy->authorize('items.delete');

		$this->addToAssertionCount(1);
	}

	public function testAuthorizeThrowsNotFoundWithoutPermission(): void
	{
		$this->actAs(['items.view.all'], 10);

		$this->expectException(PageNotFoundException::class);

		$this->policy->authorize('items.delete');
	}

	public function testAuthorizeViewPassesForOwnItem(): void
	{
		$this->actAs(['items.view.own'], 10);

		$this->policy->authorizeView($this->item());

		$this->addToAssertionCount(1);
	}

	public function testAuthorizeViewThrowsNotFoundOutsideScope(): void
	{
		$this->actAs(['items.view.own'], 99);

		$this->expectException(PageNotFoundException::class);

		$this->policy->authorizeView($this->item());
	}
}
