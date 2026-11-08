<?php

declare(strict_types=1);

namespace App\Models;

use CodeIgniter\Model;

class ItemFileModel extends Model
{
	/**
	 * File kinds that may be downloaded from the public site.
	 * Previews/thumbnails are served via the thumbnail endpoint only.
	 */
	public const PUBLIC_KINDS = ['original', 'attachment'];

	protected $table = 'item_files';

	protected $primaryKey = 'id';

	protected $returnType = 'array';

	protected $allowedFields = [
		'item_id',
		'kind',
		'original_name',
		'stored_name',
		'is_primary',
		'disk',
		'path',
		'mime_type',
		'extension',
		'file_size',
		'checksum',
	];

	protected $useTimestamps = false;
}
