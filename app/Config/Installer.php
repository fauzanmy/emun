<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Installer extends BaseConfig
{
	/**
	 * Core tables required before Emun can run.
	 */
	public array $requiredTables = [
		'collections',
		'items',
	];

	/**
	 * Future installation lock file.
	 *
	 * Reserved for v1.0 installer.
	 */
	public string $lockFile = WRITEPATH . 'install.lock';
}
