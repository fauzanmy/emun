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
		'item_type',
		'item_date',
		'status',
		'creator',
		'metadata_profile',
		'metadata',
		'metadata_version',
	];

	// Validation
	protected $validationRules      = [
		'title'         => 'required|max_length[500]',
		'collection_id' => 'required|is_natural_no_zero',
		'item_type'     => 'required|in_list[file]',
		'status'        => 'required|in_list[draft,published,archived]',		
	];
}
