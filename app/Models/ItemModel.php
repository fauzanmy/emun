<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ItemModel extends Model
{
	protected $table            = 'items';
	protected $primaryKey       = 'id';

	protected $useSoftDeletes   = true;

	protected $useTimestamps    = true;

	protected $returnType       = 'array';

	protected $allowedFields = [
		'ulid',
		'collection_id',
		'uploaded_by',
		'title',
	    'description',
		'slug',
		'item_type',
		'item_date',
		'status',
		'creator',
		'metadata_schema',
		'metadata',
		'metadata_version',
	];

	/*
	|--------------------------------------------------------------------------
	| Validation
	|--------------------------------------------------------------------------
	*/
	protected $validationRules = [
		'title'           => 'required|max_length[500]',
		'description'     => 'permit_empty|max_length[200]',
		'collection_id'   => 'required|is_natural_no_zero',
		'item_type'       => 'required|max_length[50]',
		'metadata_schema' => 'permit_empty|max_length[100]',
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
}
