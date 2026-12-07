<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Emun extends BaseConfig
{
	/**
	* Active public theme.
	*/
	public string $theme = 'default';

	/**
	* Current Emun application version.
	*/
	public string $version = '0.7.1';
	
	/**
	 * Number of items per page on public listing pages.
	 */
	public int $publicItemsPerPage = 12;
}