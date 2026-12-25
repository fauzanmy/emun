<?php

declare(strict_types=1);

namespace App\Libraries\Files;

use App\Models\CollectionModel;
use App\Models\ItemFileModel;

/**
 * Central access policy for original and attachment files.
 *
 * Thumbnails are decorative and are not subject to this policy.
 * Every file response (download, view, remote temporary URL) must be
 * authorized here before it is produced.
 */
class FileAccessService
{
	public const ACCESS_PUBLIC        = 'public';
	public const ACCESS_AUTHENTICATED = 'authenticated';
	public const ACCESS_PRIVATE       = 'private';

	public const ACCESS_VALUES = [
		self::ACCESS_PUBLIC,
		self::ACCESS_AUTHENTICATED,
		self::ACCESS_PRIVATE,
	];

	public const ALLOW          = 'allow';
	public const LOGIN_REQUIRED = 'login';
	public const DENY           = 'deny';

	public const PERMISSION_PRIVATE = 'files.access.private';

	/**
	 * Public frontend decision.
	 *
	 * Gates (all must pass): item published, collection readable
	 * by this visitor (public, or internal when signed in), then the
	 * file's own access policy.
	 *
	 * @param array<string, mixed> $file
	 * @param array<string, mixed> $item
	 * @param array<string, mixed> $collection
	 */
	public function decidePublic(array $file, array $item, array $collection): string
	{
		if (! in_array($file['kind'] ?? '', ItemFileModel::PUBLIC_KINDS, true)) {
			return self::DENY;
		}

		if (($item['status'] ?? '') !== 'published' || ! empty($item['deleted_at'])) {
			return self::DENY;
		}

		if (
			! in_array($collection['visibility'] ?? '', CollectionModel::readableVisibilities(), true)
			|| ! empty($collection['deleted_at'])
		) {
			return self::DENY;
		}

		$access = $this->accessOf($file);

		if ($access === self::ACCESS_PUBLIC) {
			return self::ALLOW;
		}

		if (! emun_logged_in()) {
			return self::LOGIN_REQUIRED;
		}

		if ($access === self::ACCESS_AUTHENTICATED) {
			return self::ALLOW;
		}

		// Private: needs the file permission AND item-level rights.
		$user = auth()->user();

		if (! $user->can(self::PERMISSION_PRIVATE)) {
			return self::DENY;
		}

		return $this->hasItemRights($user, $item)
			? self::ALLOW
			: self::DENY;
	}

	/**
	 * Dashboard decision.
	 *
	 * The caller has already verified the item scope (files.manage.all/own),
	 * which acts as the item-level right. Only private files need more.
	 *
	 * @param array<string, mixed> $file
	 */
	public function decideDashboard(array $file): string
	{
		if (! in_array($file['kind'] ?? '', ItemFileModel::PUBLIC_KINDS, true)) {
			return self::ALLOW;
		}

		if ($this->accessOf($file) !== self::ACCESS_PRIVATE) {
			return self::ALLOW;
		}

		return auth()->user()->can(self::PERMISSION_PRIVATE)
			? self::ALLOW
			: self::DENY;
	}

	/**
	 * Dashboard delete decision.
	 *
	 * Like decideDashboard(), except that the owner of the parent item may
	 * always delete its files, private ones included. A manager without
	 * files.access.private cannot delete another owner's private file.
	 *
	 * @param array<string, mixed> $file
	 * @param array<string, mixed> $item The parent item.
	 */
	public function decideDashboardDelete(array $file, array $item): string
	{
		$userId = (int) auth()->id();

		if ($userId > 0 && (int) ($item['owner_id'] ?? 0) === $userId) {
			return self::ALLOW;
		}

		return $this->decideDashboard($file);
	}

	/**
	 * Unknown or missing values fail closed as private.
	 *
	 * @param array<string, mixed> $file
	 */
	private function accessOf(array $file): string
	{
		$access = (string) ($file['access'] ?? self::ACCESS_PRIVATE);

		return in_array($access, self::ACCESS_VALUES, true)
			? $access
			: self::ACCESS_PRIVATE;
	}

	/**
	 * @param array<string, mixed> $item
	 */
	private function hasItemRights(object $user, array $item): bool
	{
		if ($user->can('items.view.all')) {
			return true;
		}

		return $user->can('items.view.own')
			&& (int) ($item['owner_id'] ?? 0) === (int) $user->id;
	}
}