<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class CollectionModel extends Model
{
	protected $table = 'collections';

	protected $primaryKey = 'id';

	protected $useSoftDeletes = true;

	protected $useTimestamps = true;

	protected $allowedFields = [
		'parent_id',
		'created_by',
		'name',
		'slug',
		'description',
		'visibility',
		'sort_order',
	];

	protected $validationRules = [
		'parent_id'   => 'permit_empty|is_natural_no_zero|is_not_unique[collections.id]',
		'name'        => 'required|max_length[200]',
		'description' => 'permit_empty',
		'visibility' => 'required|in_list[private,internal,public]',
		'sort_order'  => 'permit_empty|integer|greater_than_equal_to[0]',
	];

	/**
	 * Visibility values the current visitor may read: public for everyone,
	 * internal for signed-in users as well. Private collections are only
	 * available in the dashboard.
	 *
	 * @return list<string>
	 */
	public static function readableVisibilities(): array
	{
		return emun_logged_in() ? ['public', 'internal'] : ['public'];
	}

	/**
	 * Limit the query to collections the current visitor may read.
	 */
	public function whereReadable(): static
	{
		return $this->whereIn('collections.visibility', self::readableVisibilities());
	}

	/**
	 * Check whether a collection has active items.
	 */
	public function hasActiveItems(int $collectionId): bool
	{
		return $this->db->table('items')
			->where('collection_id', $collectionId)
			->where('deleted_at', null)
			->countAllResults() > 0;
	}

	/**
	 * Check whether a collection has active child collections.
	 */
	public function hasActiveChildren(int $collectionId): bool
	{
		return $this->db->table($this->table)
			->where('parent_id', $collectionId)
			->where('deleted_at', null)
			->countAllResults() > 0;
	}

	/**
	 * Get the maximum depth of an active collection subtree.
	 *
	 * The collection itself is counted as level 1.
	 * Returns PHP_INT_MAX if a circular hierarchy is detected.
	 */
	public function getActiveSubtreeHeight(int $collectionId): int
	{
		$collections = $this->select('id, parent_id')->findAll();

		$childrenByParent = [];

		foreach ($collections as $collection) {
			if ($collection['parent_id'] === null) {
				continue;
			}

			$parentId = (int) $collection['parent_id'];

			$childrenByParent[$parentId][] = (int) $collection['id'];
		}

		$stack = [
			[$collectionId, 1],
		];

		$visited  = [];
		$maxDepth = 0;

		while ($stack !== []) {
			[$currentId, $depth] = array_pop($stack);

			// Detect an existing circular hierarchy.
			if (isset($visited[$currentId])) {
				return PHP_INT_MAX;
			}

			$visited[$currentId] = true;
			$maxDepth = max($maxDepth, $depth);

			foreach ($childrenByParent[$currentId] ?? [] as $childId) {
				$stack[] = [$childId, $depth + 1];
			}
		}

		return $maxDepth;
	}


	public function generateUniqueSlug(string $name): string
	{
		$original = make_slug($name);
		$original = $original !== '' ? $original : 'collection';

		$slug    = $original;
		$counter = 1;

		while ($this->withDeleted()->where('slug', $slug)->countAllResults() > 0) {
			$slug = $original . '-' . $counter;
			$counter++;
		}

		return $slug;
	}

	public function findBySlug(string $slug): ?array
	{
		return $this->where('slug', $slug)->first();
	}
}