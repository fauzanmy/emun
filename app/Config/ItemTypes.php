<?php

/**
 * @file app/Config/ItemTypes.php
 * 
 */

namespace Config;

use CodeIgniter\Config\BaseConfig;

class ItemTypes extends BaseConfig
{
	/**
	 * Metadata schema by item type.
	 *
	 * @var array<string, array<int, string>>
	 */
	
	/**
	 * Kind of digital object (what the files are).
	 *
	 * @var array<string, string>
	 */
	public array $types = [
		'document' => 'Document',
		'image'    => 'Image',
		'audio'    => 'Audio',
		'video'    => 'Video',
		'dataset'  => 'Dataset',
	];

	/**
	 * Metadata schema labels (how the item is described).
	 *
	 * @var array<string, string>
	 */
	public array $schemaLabels = [
		'general' => 'General',
		'book'    => 'Book',
		'thesis'  => 'Thesis',
		'journal' => 'Journal',
		'report'  => 'Report',
		'archive' => 'Archive',
		'kitab'   => 'Kitab',
	];

	/**
	 * Metadata fields by schema. Keys must match $schemaLabels.
	 *
	 * @var array<string, array<int, string>>
	 */
	public array $schemas = [

		'general' => ['publisher', 'subject', 'description'],

		'book'    => ['isbn', 'publisher', 'edition', 'language'],

		'thesis'  => ['advisor', 'faculty', 'department', 'degree', 'abstract'],

		'journal' => ['issn', 'volume', 'issue', 'publisher', 'language'],

		'report'  => ['institution', 'report_number', 'publisher', 'language'],

		'archive' => ['reference_code', 'creator', 'date_range', 'extent'],

		'kitab'   => ['author', 'editor', 'publisher', 'language'],
	];
}
