<?php

declare(strict_types=1);

namespace App\Libraries\Items;

use CodeIgniter\BaseModel;
use CodeIgniter\Database\BaseBuilder;
use CodeIgniter\Exceptions\PageNotFoundException;

/**
 * Central authorization for dashboard item operations.
 *
 * Scope rules:
 * - "all" permissions apply to every item and are not bound by locks.
 * - "own" permissions apply only to items owned by the current user and
 *   are blocked while the item is locked.
 *
 * Refusals are 404s, so a user cannot tell a forbidden item or action
 * apart from a missing one.
 */
class ItemPolicy
{
	/**
	 * Require a permission from the current user.
	 *
	 * @throws PageNotFoundException When the user lacks it.
	 */
	public function authorize(string $permission): void
	{
		if (! auth()->user()->can($permission)) {
			throw PageNotFoundException::forPageNotFound();
		}
	}

	/**
	 * Require that the current user may view the item.
	 *
	 * @param array<string, mixed> $item
	 *
	 * @throws PageNotFoundException When the item is outside the user's scope.
	 */
	public function authorizeView(array $item): void
	{
		if (! $this->canView($item)) {
			throw PageNotFoundException::forPageNotFound();
		}
	}

	/**
	 * @param array<string, mixed> $item
	 */
	public function canView(array $item): bool
	{
		$user = auth()->user();

		if ($user->can('items.view.all')) {
			return true;
		}

		return $user->can('items.view.own') && $this->isOwner($item);
	}

	/**
	 * Limit an item query to the items the current user may view.
	 *
	 * Returns false, leaving the query untouched, when the user may view
	 * no items at all; the caller decides how to refuse.
	 *
	 * @param BaseModel|BaseBuilder $query
	 */
	public function scopeViewable(
		BaseModel|BaseBuilder $query,
		string $ownerColumn = 'owner_id'
	): bool {
		$user = auth()->user();

		if ($user->can('items.view.all')) {
			return true;
		}

		if (! $user->can('items.view.own')) {
			return false;
		}

		$query->where($ownerColumn, auth()->id());

		return true;
	}

	/**
	 * @param array<string, mixed> $item
	 * @param bool                 $ignoreLock Use to tell "no access" apart
	 *                                         from "locked" for messaging.
	 */
	public function canEdit(array $item, bool $ignoreLock = false): bool
	{
		return $this->canWrite(
			$item,
			'items.edit.all',
			'items.edit.own',
			$ignoreLock
		);
	}

	/**
	 * @param array<string, mixed> $item
	 */
	public function canManageFiles(array $item, bool $ignoreLock = false): bool
	{
		return $this->canWrite(
			$item,
			'files.manage.all',
			'files.manage.own',
			$ignoreLock
		);
	}

	public function canLock(): bool
	{
		return auth()->user()->can('items.lock');
	}

	/**
	 * Driver-safe boolean read (MySQL returns 0/1, PostgreSQL t/f).
	 *
	 * @param array<string, mixed> $item
	 */
	public function isLocked(array $item): bool
	{
		return in_array(
			$item['is_locked'] ?? false,
			[true, 1, '1', 't', 'true'],
			true
		);
	}

	/**
	 * @param array<string, mixed> $item
	 */
	private function canWrite(
		array $item,
		string $allPermission,
		string $ownPermission,
		bool $ignoreLock
	): bool {
		$user = auth()->user();

		if ($user->can($allPermission)) {
			return true;
		}

		if (! $user->can($ownPermission) || ! $this->isOwner($item)) {
			return false;
		}

		return $ignoreLock || ! $this->isLocked($item);
	}

	/**
	 * @param array<string, mixed> $item
	 */
	private function isOwner(array $item): bool
	{
		return (int) ($item['owner_id'] ?? 0) === (int) auth()->id();
	}
}