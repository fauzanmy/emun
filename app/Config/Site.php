<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

class Site extends BaseConfig
{
	public string $siteTitle = 'CI4 Repository Digital';

	public string $siteTagline = 'Open Knowledge for Everyone';

	public string $siteDesc = 'Digital repository platform powered by CodeIgniter 4';

	public string $siteLogo = '/dashboard/images/logo.png';

	public string $siteFavicon = '/favicon.ico';
}
