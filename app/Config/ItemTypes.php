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
	
	public array $schemas = [

		'general' => [
			'publisher',
			'subject',
			'description',
		],

		'document' => [
			'publisher',
			'subject',
			'description',
			'language',
		],

		'thesis' => [
			'advisor',
			'faculty',
			'department',
			'degree',
			'abstract',
		],

		'book' => [
			'isbn',
			'publisher',
			'edition',
			'language',
		],

		'photo' => [
			'photographer',
			'camera',
			'location',
		],

		'video' => [
			'producer',
			'duration',
			'resolution',
		],

		'dataset' => [
			'format',
			'source',
			'license',
		],
	];
}
