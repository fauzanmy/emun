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

	public function generateUniqueSlug(string $name): string
	{
		$original = url_title($name, '-', true);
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