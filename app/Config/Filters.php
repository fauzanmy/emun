<?php

namespace Config;

use CodeIgniter\Config\Filters as BaseFilters;
use CodeIgniter\Filters\Cors;
use CodeIgniter\Filters\DebugToolbar;
use CodeIgniter\Filters\ForceHTTPS;
use CodeIgniter\Filters\Honeypot;
use CodeIgniter\Filters\InvalidChars;
use CodeIgniter\Filters\PerformanceMetrics;
use CodeIgniter\Filters\SecureHeaders;

// Shield Filters
use CodeIgniter\Shield\Filters\SessionAuth;
use CodeIgniter\Shield\Filters\TokenAuth;
use CodeIgniter\Shield\Filters\ChainAuth;
use CodeIgniter\Shield\Filters\GroupFilter;
use CodeIgniter\Shield\Filters\PermissionFilter;

class Filters extends BaseFilters
{
	/**
	 * Configures aliases for Filter classes to
	 * make reading things nicer and simpler.
	 *
	 * @var array<string, class-string|list<class-string>>
	 *
	 * [filter_name => classname]
	 * or [filter_name => [classname1, classname2, ...]]
	 */
	public array $aliases = [
		'csrf'          => \App\Filters\CsrfFilter::class,
		'toolbar'       => \App\Filters\InstallationAwareToolbar::class,
		'honeypot'      => Honeypot::class,
		'invalidchars'  => InvalidChars::class,
		'secureheaders' => SecureHeaders::class,
		'cors'          => Cors::class,
		'forcehttps'    => ForceHTTPS::class,
		'pagecache'     => \App\Filters\GuestPageCacheFilter::class,
		'performance'   => PerformanceMetrics::class,
		
		// Shield filters
		'auth'          => SessionAuth::class,
		'auth-token'    => TokenAuth::class,
		'auth-rates'    => \CodeIgniter\Shield\Filters\AuthRates::class,
		'chainauth'     => ChainAuth::class,
		'group'         => GroupFilter::class,
		'permission'    => PermissionFilter::class,

		// Install
		'install'   => \App\Filters\InstallFilter::class,

		// Site Settings: public registration toggle
		'registration' => \App\Filters\RegistrationFilter::class,
	];

	/**
	 * List of special required filters.
	 *
	 * The filters listed here are special. They are applied before and after
	 * other kinds of filters, and always applied even if a route does not exist.
	 *
	 * Filters set by default provide framework functionality. If removed,
	 * those functions will no longer work.
	 *
	 * @see https://codeigniter.com/user_guide/incoming/filters.html#provided-filters
	 *
	 * @var array{before: list<string>, after: list<string>}
	 */
	public array $required = [
		'before' => [
			'forcehttps', // Force Global Secure Requests
			'pagecache',  // Guest page cache (App\Filters\GuestPageCacheFilter)
		],
		'after' => [
			'pagecache',   // Web Page Caching
			'performance', // Performance Metrics
			'toolbar',     // Debug Toolbar
		],
	];

	/**
	 * List of filter aliases that are always
	 * applied before and after every request.
	 *
	 * @var array{
	 *     before: array<string, array{except: list<string>|string}>|list<string>,
	 *     after: array<string, array{except: list<string>|string}>|list<string>
	 * }
	 */
	public array $globals = [
		'before' => [
			'install',
			// Checks POST/PUT/PATCH/DELETE only; GET never starts a session.
			'csrf' => ['except' => [
				// View counter beacon: sent from cached pages, which carry no token.
				'items/*/view',
				// Like / unlike: same reason; AJAX-only and SameSite=Lax instead.
				'items/*/like',
				'items/*/unlike',
			]],
			'invalidchars',
		],
		'after' => [
			// 'honeypot',
			'secureheaders',
		],
	];

	/**
	 * List of filter aliases that works on a
	 * particular HTTP method (GET, POST, etc.).
	 *
	 * Example:
	 * 'POST' => ['foo', 'bar']
	 *
	 * If you use this, you should disable auto-routing because auto-routing
	 * permits any HTTP method to access a controller. Accessing the controller
	 * with a method you don't expect could bypass the filter.
	 *
	 * @var array<string, list<string>>
	 */
	public array $methods = [];

	/**
	 * List of filter aliases that should run on any
	 * before or after URI patterns.
	 *
	 * Example:
	 * 'isLoggedIn' => ['before' => ['account/*', 'profiles/*']]
	 *
	 * @var array<string, array<string, list<string>>>
	 */
    public array $filters = [
        'auth-rates' => [
            'before' => ['login*', 'register', 'auth/*'],
        ],
        'registration' => [
            'before' => ['register'],
        ],
    ];
}
