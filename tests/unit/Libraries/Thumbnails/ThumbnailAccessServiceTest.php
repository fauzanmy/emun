<?php

declare(strict_types=1);

namespace Tests\Unit\Libraries\Thumbnails;

use App\Libraries\Thumbnails\ThumbnailAccessService as Access;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Matrix of contract section 9.1.
 *
 * @internal
 */
final class ThumbnailAccessServiceTest extends TestCase
{
	/**
	 * @return iterable<string, array{string, string, string}>
	 */
	public static function matrix(): iterable
	{
		//                           access           viewer      expected
		yield 'public/visitor'        => ['public',        'visitor',  Access::ALLOW];
		yield 'public/user'           => ['public',        'user',     Access::ALLOW];
		yield 'authenticated/visitor' => ['authenticated', 'visitor',  Access::LOGIN_REQUIRED];
		yield 'authenticated/user'    => ['authenticated', 'user',     Access::ALLOW];
		yield 'private/visitor'       => ['private',       'visitor',  Access::LOGIN_REQUIRED];
		yield 'private/user'          => ['private',       'user',     Access::DENY];
		yield 'private/owner'         => ['private',       'owner',    Access::ALLOW];
		yield 'private/manager'       => ['private',       'manager',  Access::ALLOW];
		yield 'unknown/user'          => ['secret',        'user',     Access::DENY];
		yield 'unknown/visitor'       => ['secret',        'visitor',  Access::LOGIN_REQUIRED];
		yield 'unknown/owner'         => ['secret',        'owner',    Access::ALLOW];
	}

	#[DataProvider('matrix')]
	public function testDecisionFollowsTheMatrix(string $access, string $viewer, string $expected): void
	{
		$this->assertSame(
			$expected,
			(new Access())->decide($this->row($access), $this->viewer($viewer))
		);
	}

	public function testDecisionIgnoresTheItemThatUsesTheAsset(): void
	{
		// Rows of the same asset used by a published item keep the asset's access.
		$row = $this->row('private') + ['item_id' => 7, 'status' => 'published'];

		$this->assertSame(Access::DENY, (new Access())->decide($row, $this->viewer('user')));
	}

	public function testOwnerMustMatchExactly(): void
	{
		$row = $this->row('private');
		$row['metadata'] = json_encode(['owner_id' => '10']);

		$this->assertSame(Access::DENY, (new Access())->decide($row, $this->viewer('owner')));
	}

	public function testMissingMetadataDeniesNonManagers(): void
	{
		$row = ['access' => 'private', 'metadata' => null];

		$this->assertSame(Access::DENY, (new Access())->decide($row, $this->viewer('owner')));
		$this->assertSame(Access::ALLOW, (new Access())->decide($row, $this->viewer('manager')));
	}

	public function testCacheControlFollowsTheAccessLevel(): void
	{
		$access = new Access();

		$this->assertSame('public, max-age=31536000, immutable', $access->cacheControl($this->row('public')));
		$this->assertSame('private, no-cache', $access->cacheControl($this->row('authenticated')));
		$this->assertSame('private, no-store', $access->cacheControl($this->row('private')));
		$this->assertSame('private, no-store', $access->cacheControl($this->row('unknown')));
	}

	// ------------------------------------------------------------------

	/**
	 * @return array<string, mixed>
	 */
	private function row(string $access): array
	{
		return [
			'access'   => $access,
			'metadata' => json_encode(['owner_id' => 10]),
		];
	}

	private function viewer(string $kind): ?object
	{
		return match ($kind) {
			'visitor' => null,
			'user'    => $this->user(20, false),
			'owner'   => $this->user(10, false),
			'manager' => $this->user(30, true),
		};
	}

	private function user(int $id, bool $manager): object
	{
		return new class ($id, $manager) {
			public function __construct(public int $id, private bool $manager)
			{
			}

			public function can(string ...$permissions): bool
			{
				return $this->manager && in_array('media.manage.all', $permissions, true);
			}
		};
	}
}
