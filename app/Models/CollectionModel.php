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
		'name'       => 'required|max_length[200]',
		'visibility' => 'required|in_list[private,internal,public]',
	];

	public function generateUniqueSlug(string $name): string
	{
		$slug = url_title($name, '-', true);

		$original = $slug;
		$counter = 1;

		while ($this->where('slug', $slug)->countAllResults() > 0) {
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