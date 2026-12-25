<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;
use Config\ItemTypes;


class ItemModel extends Model
{
	protected $table          = 'items';
	protected $primaryKey     = 'id';
	protected $useSoftDeletes = true;
	protected $useTimestamps  = true;
	protected $returnType     = 'array';

	protected $allowedFields = [
		'ulid',
		'collection_id',
		'created_by',
		'owner_id',
		'is_locked',
		'title',
		'description',
		'slug',
		'item_type',
		'status',
		'metadata_schema',
		'metadata',
		'metadata_version',
	];

	protected function initialize(): void
	{
		$config = config(ItemTypes::class);

		$this->validationRules['item_type'] = 'required|in_list['
			. implode(',', array_keys($config->types)) . ']';

		// Schema existence and active status are validated
		// by MetadataSchemaManager in ItemController.
		$this->validationRules['metadata_schema'] = 'permit_empty|string|max_length[64]';
	}

	/*
	|--------------------------------------------------------------------------
	| Validation
	|--------------------------------------------------------------------------
	*/
	protected $validationRules = [
		'title'           => 'required|string|max_length[500]',
		'description'     => 'permit_empty|string|max_length[255]',
		'collection_id'   => 'permit_empty|is_natural_no_zero|is_not_unique[collections.id]',
		'owner_id'        => 'required|is_natural_no_zero|is_not_unique[users.id]',
		'item_type'       => 'required',
		'metadata_schema' => 'permit_empty',
		'status'          => 'required|in_list[draft,published,archived]',
	];

	/*
	|--------------------------------------------------------------------------
	| Visibility Scopes
	|--------------------------------------------------------------------------
	*/

	/**
	 * Guest / Public Repository
	 *
	 * Visible:
	 * - Public Collection
	 * - Public Item
	 * - Published Item
	 */
	public function scopePublic($builder)
	{
		return $builder
			->where('items.status', 'published')
			->where('items.deleted_at', null)
			->where('collections.deleted_at', null)
			->where('collections.visibility', 'public');
	}

	/**
	 * Authenticated User
	 *
	 * Visible:
	 * - Public
	 * - Internal
	 * - Published Only
	 */
	public function scopeInternal($builder)
	{
		return $builder
			->where('items.status', 'published')
			->where('items.deleted_at', null)
			->where('collections.deleted_at', null)
			->whereIn('collections.visibility', [
				'public',
				'internal',
			]);
	}

	/**
	 * Current visitor: internal rules for a signed-in user, public rules
	 * for a guest. Used by every frontend listing. The sitemap is the same
	 * for everyone and stays limited to public collections.
	 */
	public function scopeVisible($builder)
	{
		return emun_logged_in()
			? $this->scopeInternal($builder)
			: $this->scopePublic($builder);
	}

	/**
	 * Administrator
	 *
	 * Visible:
	 * - Draft
	 * - Published
	 * - Archived
	 * - Public
	 * - Internal
	 * - Private
	 */
	public function scopeAdmin($builder)
	{
		return $builder;
	}

	/**
	 * Longest base slug; leaves room for a "-N" suffix in the 255-char column.
	 */
	private const SLUG_MAX_LENGTH = 200;

	/**
	 * Generate a unique item slug from a title or a user-typed slug.
	 */
	public function generateUniqueSlug(
		string $title,
		?int $ignoreId = null
	): string {
		$original = make_slug($title);

		if (mb_strlen($original) > self::SLUG_MAX_LENGTH) {
			$original = rtrim(mb_substr($original, 0, self::SLUG_MAX_LENGTH), '-');
		}

		if ($original === '') {
			$original = 'item';
		}

		$slug = $original;
		$counter = 1;

		while (true) {
			$builder = $this->db->table($this->table)
				->where('slug', $slug);

			if ($ignoreId !== null) {
				$builder->where('id !=', $ignoreId);
			}

			if ($builder->countAllResults() === 0) {
				return $slug;
			}

			$slug = $original . '-' . $counter;
			$counter++;
		}
	}
}
