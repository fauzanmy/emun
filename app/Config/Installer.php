<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Installer extends BaseConfig
{
	/**
	 * Core tables required before Emun can run.
	 *
	 * Used for backward compatibility with existing installations.
	 */
	public array $requiredTables = [
		'collections',
		'items',
	];

	/**
	 * Permanent installation marker.
	 */
	public string $lockFile = WRITEPATH . 'installed.lock';

	/**
	 * Indicates that installation has started
	 * but has not yet completed.
	 */
	public string $progressFile = WRITEPATH . '.installing';

	/**
	 * Prevents concurrent installation operations.
	 */
	public string $processLockFile = WRITEPATH . '.install-process.lock';
}