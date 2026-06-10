<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class MetadataProfiles extends BaseConfig
{
	/**
	 * @var array<string, array<int, string>>
	 */
	
	public array $profiles = [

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
