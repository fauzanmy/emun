<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Default values for Site Settings.
 *
 * Runtime values are read with setting('Site.<key>') and fall back to
 * these properties. Asset keys (siteLogo, siteFavicon, ogImage) store a
 * path relative to FCPATH (e.g. "uploads/site/logo-ab12cd34.png").
 * An empty string means "use the active theme's default asset".
 */
class Site extends BaseConfig
{
	// A. General / Site Identity
	public string $siteTitle    = 'Emun';
	public string $siteTagline  = 'A home for your digital collection';
	public string $siteDesc     = 'Digital repository platform powered by CodeIgniter 4';
	public string $siteLogo     = '';
	public string $siteFavicon  = '';
	public string $contactEmail = '';

	// B. Users & Registration
	public bool $enableRegistration = true;

	// C. Footer
	public string $footerInfo    = '';
	public string $copyrightText = '';

	// D. Social Media
	public string $socialFacebook  = '';
	public string $socialInstagram = '';
	public string $socialTwitter   = '';
	public string $socialYoutube   = '';
	public string $socialLinkedin  = '';
	public string $socialThreads   = '';
	public string $socialTiktok    = '';
	public string $socialWhatsApp  = '';
	public string $socialTelegram  = '';

	// E. Homepage
	public bool $showRecentItems = true;
	public int  $recentItems     = 10;
	public bool $showCollections = true;
	public bool $showSearchForm  = true;

	// F. SEO
	public string $ogImage       = '';
	public bool   $allowIndexing = true;

	// G. Analytics & Tracking
	public string $trackingCode = '';
}