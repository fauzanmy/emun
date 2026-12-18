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
	public string $version = '0.8.3';
	
	/**
	 * Number of items per page on public listing pages.
	 */
	public int $publicItemsPerPage = 12;

	/**
	 * Number of related items shown below an item page (0 disables them).
	 */
	public int $relatedItemsLimit = 6;
}