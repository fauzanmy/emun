<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Storage Configuration.
 *
 * Defines the available storage disks and the default disk.
 */
class Storage extends BaseConfig
{
	/**
	 * Default disk used for new file uploads.
	 */
	public string $default = 'local';

	/**
	 * Available storage disks.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	public array $disks = [];

	public function __construct()
	{
		parent::__construct();

		$this->default = (string) env(
			'STORAGE_DEFAULT',
			'local'
		);

		$this->disks = [
			'local' => [
				'driver'        => 'local',
				'root'          => WRITEPATH . 'uploads',
				'public_root'   => FCPATH . 'uploads',
			],

			's3' => [
				'driver'                  => 's3',
				'key'                     => env('S3_ACCESS_KEY', ''),
				'secret'                  => env('S3_SECRET_KEY', ''),
				'region'                  => env('S3_REGION', 'us-east-1'),
				'bucket'                  => env('S3_BUCKET', ''),
				'endpoint'                => env('S3_ENDPOINT', ''),
				'public_url'              => env('S3_PUBLIC_URL', ''),
				'use_path_style_endpoint' => env(
					'S3_USE_PATH_STYLE_ENDPOINT',
					false
				),
				'prefix'                  => env('S3_PREFIX', ''),
				// Public thumbnails: <prefix>/<public_prefix>/thumbnails/...
				// (empty by default, so <prefix>/thumbnails/...).
				'public_prefix'           => env('S3_PUBLIC_PREFIX', ''),
				// Authenticated and private thumbnails live here, never in
				// the public folder.
				'protected_prefix'        => env('S3_PROTECTED_PREFIX', 'protected'),
				// true: public thumbnails also get the "public-read" ACL, for
				// providers that publish single objects instead of using a
				// bucket policy. Default false: no ACL is ever sent.
				'use_acl'                 => env('S3_USE_ACL', false),
			],
		];
	}
}