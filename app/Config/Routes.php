<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// --------------------------------------------------------------------
// Public Routes
// --------------------------------------------------------------------

// XML Sitemaps (Public)
$routes->get('sitemap.xml', 'Emun\SitemapController::index', [
	'as' => 'emun.sitemap.index',
]);

$routes->get('sitemap-pages.xml', 'Emun\SitemapController::pages', [
	'as' => 'emun.sitemap.pages',
]);

$routes->get('sitemap-collections.xml', 'Emun\SitemapController::collections', [
	'as' => 'emun.sitemap.collections',
]);

$routes->get('sitemap-tags.xml', 'Emun\SitemapController::tags', [
	'as' => 'emun.sitemap.tags',
]);

$routes->get('sitemap-items-([1-9][0-9]{0,5}).xml', 'Emun\SitemapController::items/$1', [
	'as' => 'emun.sitemap.items',
]);

// Render home page (Public)
$routes->get('/', 'Emun\HomeController::index', [
	'as' => 'emun.home',
]);

// Render single collection page (Public)
$routes->get('collections/(:segment)', 'Emun\CollectionController::show/$1', [
	'as' => 'emun.collections.show',
]);

// Render single tag page (Public)
$routes->get('tags/(:segment)', 'Emun\TagController::show/$1', [
	'as' => 'emun.tags.show',
]);

// Render single item page (Public)
$routes->get('items/(:segment)', 'Emun\ItemController::show/$1', [
	'as' => 'emun.items.show',
]);

// Item PDF under the item's own path, used as citation_pdf_url (Public, same checks as download; the name is cosmetic)
$routes->get('items/(:segment)/files/(:num)/([^/]+\.pdf)', 'Emun\DownloadController::itemPdf/$1/$2', [
	'as' => 'emun.items.pdf',
]);

// Item view counter beacon (Public, throttled, CSRF-exempt: sent from cached pages)
$routes->post('items/(:num)/view', 'Emun\ItemViewController::store/$1', [
	'as' => 'emun.items.view',
]);

// Item view and like counts (Public, throttled, CSRF-exempt, POST so no cache keeps it): keeps cached item pages current
$routes->post('items/(:num)/counts', 'Emun\ItemViewController::counts/$1', [
	'as' => 'emun.items.counts',
]);

// Item like, one per IP address (Public, throttled, CSRF-exempt: sent from cached pages, AJAX only)
$routes->post('items/(:num)/like', 'Emun\ItemLikeController::like/$1', [
	'as' => 'emun.items.like',
]);

// Render download page (Public)
$routes->get('download/(:num)', 'Emun\DownloadController::download/$1', [
	'as' => 'emun.download',
]);

// Thumbnails without a direct public URL (Public endpoint, checks access)
$routes->get('media/(:num)/(:segment)', 'Emun\MediaDeliveryController::show/$1/$2', [
	'as' => 'emun.media.thumbnail',
]);

// Search page (Public)
$routes->get('search', 'Emun\SearchController::index', [
	'as' => 'emun.search',
]);

$routes->group('', ['namespace' => 'App\Controllers\Auth'], static function ($routes) {
	$routes->get(
		'activate-account/(:segment)',
		'AccountActivationController::show/$1',
		['as' => 'auth.activate.show']
	);

	$routes->post(
		'activate-account',
		'AccountActivationController::activate',
		[
			'as'     => 'auth.activate',
			'filter' => 'auth-rates',
		]
	);
});


// --------------------------------------------------------------------
// Dashboard Routes
// All authenticated users
// --------------------------------------------------------------------

$routes->group('dash', ['filter' => 'auth'], static function ($routes) {

	// ------------------------------------------------------------
	// Dashboard Home
	// ------------------------------------------------------------

	$routes->get('/', 'Dashboard\DashboardController::index', [
		'as'     => 'dashboard',
		'filter' => 'permission:dashboard.access',
	]);


	// ------------------------------------------------------------
	// Profile
	// ------------------------------------------------------------

	// View Profile
	$routes->get('profile', 'Dashboard\ProfileController::index', [
		'as'     => 'dashboard.profile.index',
		'filter' => 'permission:profile.view',
	]);

	// Update Profile
	$routes->post('profile', 'Dashboard\ProfileController::update', [
		'as'     => 'dashboard.profile.update',
		'filter' => 'permission:profile.edit',
	]);

	// Update Password
	$routes->post('profile/password', 'Dashboard\ProfileController::updatePassword', [
		'as'     => 'dashboard.profile.password',
		'filter' => 'permission:profile.password',
	]);
});


// --------------------------------------------------------------------
// Dashboard Module Routes
// Permission Protected
// --------------------------------------------------------------------

$routes->group('dash', ['filter' => 'auth'], static function ($routes) {

	// ------------------------------------------------------------
	// Settings
	// ------------------------------------------------------------

	// Index (any settings permission; groups are filtered in the controller)
	$routes->get('settings', 'Dashboard\SettingsController::index', [
		'as'     => 'dashboard.settings.index',
		'filter' => 'permission:settings.general,settings.registration,settings.analytics,settings.images',
	]);

	// Save one group: general|registration|footer|social|homepage|seo|analytics|images
	// The permission of each group is enforced again in the controller.
	$routes->post('settings/(:segment)', 'Dashboard\SettingsController::save/$1', [
		'as'     => 'dashboard.settings.save',
		'filter' => 'permission:settings.general,settings.registration,settings.analytics,settings.images',
	]);


	// ------------------------------------------------------------
	// Collections
	// ------------------------------------------------------------

	// Index
	$routes->get('collections', 'Dashboard\CollectionsController::index', [
		'as'     => 'dashboard.collections.index',
		'filter' => 'permission:collections.view',
	]);

	// Create
	$routes->get('collections/create', 'Dashboard\CollectionsController::create', [
		'as'     => 'dashboard.collections.create',
		'filter' => 'permission:collections.create',
	]);

	// Store
	$routes->post('collections', 'Dashboard\CollectionsController::store', [
		'as'     => 'dashboard.collections.store',
		'filter' => 'permission:collections.create',
	]);

	// Edit
	$routes->get('collections/(:num)/edit', 'Dashboard\CollectionsController::edit/$1', [
		'as'     => 'dashboard.collections.edit',
		'filter' => 'permission:collections.edit',
	]);

	// Update
	$routes->post('collections/(:num)', 'Dashboard\CollectionsController::update/$1', [
		'as'     => 'dashboard.collections.update',
		'filter' => 'permission:collections.edit',
	]);

	// Delete
	$routes->post('collections/(:num)/delete', 'Dashboard\CollectionsController::delete/$1', [
		'as'     => 'dashboard.collections.delete',
		'filter' => 'permission:collections.delete',
	]);

	// ------------------------------------------------------------
	// Tags
	// ------------------------------------------------------------

	// Index
	$routes->get('tags', 'Dashboard\TagsController::index', [
		'as'     => 'dashboard.tags.index',
		'filter' => 'permission:tags.view',
	]);

	// Search (JSON suggestions for the item form's tag input)
	$routes->get('tags/search', 'Dashboard\TagsController::search', [
		'as'     => 'dashboard.tags.search',
		'filter' => 'permission:tags.assign',
	]);

	// Create
	$routes->get('tags/create', 'Dashboard\TagsController::create', [
		'as'     => 'dashboard.tags.create',
		'filter' => 'permission:tags.create',
	]);

	// Store
	$routes->post('tags', 'Dashboard\TagsController::store', [
		'as'     => 'dashboard.tags.store',
		'filter' => 'permission:tags.create',
	]);

	// Edit
	$routes->get('tags/(:num)/edit', 'Dashboard\TagsController::edit/$1', [
		'as'     => 'dashboard.tags.edit',
		'filter' => 'permission:tags.edit',
	]);

	// Update
	$routes->post('tags/(:num)', 'Dashboard\TagsController::update/$1', [
		'as'     => 'dashboard.tags.update',
		'filter' => 'permission:tags.edit',
	]);

	// Delete
	$routes->post('tags/(:num)/delete', 'Dashboard\TagsController::delete/$1', [
		'as'     => 'dashboard.tags.delete',
		'filter' => 'permission:tags.delete',
	]);
	
	// ------------------------------------------------------------
	// Items
	// ------------------------------------------------------------

	// Index
	$routes->get('items', 'Dashboard\ItemController::index', [
		'as'     => 'dashboard.items.index',
		'filter' => 'permission:items.view.all,items.view.own',
	]);

	// Batch Draft Upload
	$routes->get('items/upload', 'Dashboard\FileController::uploadBatch', [
		'as'     => 'dashboard.items.upload',
		'filter' => 'permission:files.upload.batch',
	]);

	// Store Batch Upload
	$routes->post('items/upload', 'Dashboard\FileController::storeBatch', [
		'as'     => 'dashboard.items.upload.store',
		'filter' => 'permission:files.upload.batch',
	]);

	// Create
	$routes->get('items/create', 'Dashboard\ItemController::create', [
		'as'     => 'dashboard.items.create',
		'filter' => 'permission:items.create',
	]);

	// Store
	$routes->post('items', 'Dashboard\ItemController::store', [
		'as'     => 'dashboard.items.store',
		'filter' => 'permission:items.create',
	]);

	// Show
	$routes->get('items/(:num)', 'Dashboard\ItemController::show/$1', [
		'as'     => 'dashboard.items.show',
		'filter' => 'permission:items.view.all,items.view.own',
	]);

	// Edit
	$routes->get('items/(:num)/edit', 'Dashboard\ItemController::edit/$1', [
		'as'     => 'dashboard.items.edit',
		'filter' => 'permission:items.edit.all,items.edit.own',
	]);

	// Update
	$routes->post('items/(:num)', 'Dashboard\ItemController::update/$1', [
		'as'     => 'dashboard.items.update',
		'filter' => 'permission:items.edit.all,items.edit.own',
	]);

	// Delete
	$routes->post('items/(:num)/delete', 'Dashboard\ItemController::delete/$1', [
		'as'     => 'dashboard.items.delete',
		'filter' => 'permission:items.delete',
	]);

	// Restore
	$routes->post('items/(:num)/restore', 'Dashboard\ItemController::restore/$1', [
		'as'     => 'dashboard.items.restore',
		'filter' => 'permission:items.restore',
	]);

	// Bulk
	$routes->post('items/bulk', 'Dashboard\ItemController::bulk', [
		'as'     => 'dashboard.items.bulk',
		'filter' => 'permission:items.bulk',
	]);

	// Force Delete
	$routes->post('items/(:num)/force-delete', 'Dashboard\ItemController::forceDelete/$1', [
		'as'     => 'dashboard.items.force-delete',
		'filter' => 'permission:items.force_delete',
	]);


	// ------------------------------------------------------------
	// Files
	// ------------------------------------------------------------

	// Index
	$routes->get('items/(:num)/files', 'Dashboard\FileController::index/$1', [
		'as'     => 'dashboard.files.index',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// Create
	$routes->get('items/(:num)/files/create', 'Dashboard\FileController::create/$1', [
		'as'     => 'dashboard.files.create',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// Store
	$routes->post('items/(:num)/files', 'Dashboard\FileController::store/$1', [
		'as'     => 'dashboard.files.store',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// View
	$routes->get('files/(:num)/view', 'Dashboard\FileController::view/$1', [
		'as'     => 'dashboard.files.view',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// Download
	$routes->get('files/(:num)/download', 'Dashboard\FileController::download/$1', [
		'as'     => 'dashboard.files.download',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// Edit
	$routes->get('files/(:num)/edit', 'Dashboard\FileController::edit/$1', [
		'as'     => 'dashboard.files.edit',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// Update
	$routes->post('files/(:num)', 'Dashboard\FileController::update/$1', [
		'as'     => 'dashboard.files.update',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);

	// Delete
	$routes->post('files/(:num)/delete', 'Dashboard\FileController::delete/$1', [
		'as'     => 'dashboard.files.delete',
		'filter' => 'permission:files.manage.all,files.manage.own',
	]);


	// ------------------------------------------------------------
	// Media Gallery
	// ------------------------------------------------------------

	// Index
	$routes->get('media', 'Dashboard\\MediaController::index', [
		'as'     => 'dashboard.media.index',
		'filter' => 'permission:media.view',
	]);

	// Picker (HTML fragment for the item edit page)
	$routes->get('media/picker', 'Dashboard\\MediaController::picker', [
		'as'     => 'dashboard.media.picker',
		'filter' => 'permission:media.use',
	]);

	// Detail
	$routes->get('media/(:num)', 'Dashboard\\MediaController::show/$1', [
		'as'     => 'dashboard.media.show',
		'filter' => 'permission:media.view',
	]);

	// Change visibility (owner or media.manage.all, checked in the controller)
	$routes->post('media/(:num)/access', 'Dashboard\\MediaController::updateAccess/$1', [
		'as'     => 'dashboard.media.access',
		'filter' => 'permission:media.view',
	]);

	// Delete (owner or media.manage.all, checked in the controller)
	$routes->post('media/(:num)/delete', 'Dashboard\\MediaController::delete/$1', [
		'as'     => 'dashboard.media.delete',
		'filter' => 'permission:media.view',
	]);


	// ------------------------------------------------------------
	// Themes
	// ------------------------------------------------------------

	// Index
	$routes->get('themes', 'Dashboard\ThemeController::index', [
		'as'     => 'themes.index',
		'filter' => 'permission:themes.manage',
	]);

	// Activate
	$routes->post('themes/activate/(:segment)', 'Dashboard\ThemeController::activate/$1', [
		'as'     => 'themes.activate',
		'filter' => 'permission:themes.manage',
	]);

	// Install
	$routes->post('themes/install', 'Dashboard\ThemeController::install', [
		'as'     => 'themes.install',
		'filter' => 'permission:themes.manage',
	]);

	// Delete
	$routes->post('themes/delete/(:segment)', 'Dashboard\ThemeController::delete/$1', [
		'as'     => 'themes.delete',
		'filter' => 'permission:themes.manage',
	]);

	// Screenshot
	$routes->get('themes/screenshot/(:segment)', 'Dashboard\ThemeController::screenshot/$1', [
		'as'     => 'themes.screenshot',
		'filter' => 'permission:themes.manage',
	]);


	// ------------------------------------------------------------
	// Users
	// ------------------------------------------------------------

	// Index
	$routes->get('users', 'Dashboard\\UsersController::index', [
		'as'     => 'dashboard.users.index',
		'filter' => 'permission:users.view',
	]);

	// Create
	$routes->get('users/create', 'Dashboard\\UsersController::create', [
		'as'     => 'dashboard.users.create',
		'filter' => 'permission:users.create',
	]);

	// Store
	$routes->post('users', 'Dashboard\\UsersController::store', [
		'as'     => 'dashboard.users.store',
		'filter' => 'permission:users.create',
	]);


	$routes->post(
		'users/(:num)/resend-activation',
		'Dashboard\\UsersController::resendActivationEmail/$1',
		[
			'as'     => 'dashboard.users.resend-activation',
			'filter' => 'permission:users.activate',
		]
	);


	// ------------------------------------------------------------
	// Future Modules
	// ------------------------------------------------------------

	// Statistics
	// Logs
});


// --------------------------------------------------------------------
// Installation Routes
// --------------------------------------------------------------------

$routes->group('setup', static function ($routes) {

	// Welcome
	$routes->get('/', 'SetupController::welcome', [
		'as' => 'setup.welcome',
	]);

	// Requirements
	$routes->get('requirements', 'SetupController::requirements', [
		'as' => 'setup.requirements',
	]);

	// Database Configuration
	$routes->get('database', 'SetupController::database', [
		'as' => 'setup.database',
	]);

	$routes->post('database', 'SetupController::saveDatabase', [
		'as' => 'setup.database.save',
	]);

	// Migration
	$routes->get('migration', 'SetupController::migration', [
		'as' => 'setup.migration',
	]);

	// Administrator
	$routes->get('administrator', 'SetupController::administrator', [
		'as' => 'setup.administrator',
	]);

	$routes->post('administrator', 'SetupController::createAdministrator', [
		'as' => 'setup.administrator.create',
	]);

	// Complete
	$routes->get('complete', 'SetupController::complete', [
		'as' => 'setup.complete',
	]);
});


// --------------------------------------------------------------------
// Authentication Routes (CodeIgniter Shield)
// --------------------------------------------------------------------

service('auth')->routes($routes);
