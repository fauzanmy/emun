<?php

declare(strict_types=1);

namespace App\Libraries\Thumbnails;

use App\Models\ItemFileModel;

/**
 * Who may see a thumbnail asset.
 *
 * The decision depends only on the asset (its access level and owner), never
 * on the item that uses it: a public item does not publish a private
 * thumbnail, and using a thumbnail does not grant access to its source.
 *
 *   public         everyone
 *   authenticated  any logged-in user
 *   private        the asset owner, or a user with media.manage.all
 *
 * An unknown access value fails closed as private.
 */
class ThumbnailAccessService
{
	public const ALLOW          = 'allow';
	public const LOGIN_REQUIRED = 'login';
	public const DENY           = 'deny';

	public const PERMISSION_MANAGE_ALL = 'media.manage.all';

	/**
	 * Cache-Control of a delivered thumbnail, by access level.
	 */
	private const CACHE_CONTROL = [
		ThumbnailService::ACCESS_PUBLIC        => 'public, max-age=31536000, immutable',
		ThumbnailService::ACCESS_AUTHENTICATED => 'private, no-cache',
		ThumbnailService::ACCESS_PRIVATE       => 'private, no-store',
	];

	/**
	 * @param array<string, mixed> $row  An item_files thumbnail row
	 * @param object|null          $user A Shield user, or null for a visitor
	 */
	public function decide(array $row, ?object $user): string
	{
		$access = $this->accessOf($row);

		if ($access === ThumbnailService::ACCESS_PUBLIC) {
			return self::ALLOW;
		}

		if ($user === null) {
			return self::LOGIN_REQUIRED;
		}

		if ($access === ThumbnailService::ACCESS_AUTHENTICATED) {
			return self::ALLOW;
		}

		return $this->canManage($row, $user) ? self::ALLOW : self::DENY;
	}

	/**
	 * Whether the user owns the asset or may manage all media.
	 *
	 * @param array<string, mixed> $row
	 */
	public function canManage(array $row, object $user): bool
	{
		if ($user->can(self::PERMISSION_MANAGE_ALL)) {
			return true;
		}

		$ownerId = ItemFileModel::decodeMetadata($row['metadata'] ?? null)['owner_id'] ?? null;

		return is_int($ownerId) && $ownerId > 0 && $ownerId === (int) ($user->id ?? 0);
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public function cacheControl(array $row): string
	{
		return self::CACHE_CONTROL[$this->accessOf($row)];
	}

	/**
	 * @param array<string, mixed> $row
	 */
	public function accessOf(array $row): string
	{
		$access = (string) ($row['access'] ?? ThumbnailService::ACCESS_PRIVATE);

		return isset(self::CACHE_CONTROL[$access])
			? $access
			: ThumbnailService::ACCESS_PRIVATE;
	}
}
