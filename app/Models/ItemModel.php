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
	 * Generate a unique item slug.
	 */
	public function generateUniqueSlug(
		string $title,
		?int $ignoreId = null
	): string {
		$original = url_title($title, '-', true);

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
