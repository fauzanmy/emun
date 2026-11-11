<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// --------------------------------------------------------------------
// Public Routes
// --------------------------------------------------------------------

// Render home page (Public)
$routes->get('/', 'Emun\HomeController::index',
[
	'as' => 'emun.home',
]);

// Render single colecction page (Public)
$routes->get('collections/(:segment)', 'Emun\CollectionController::show/$1',
[
	'as' => 'emun.collections.show',
]);

// Render single item page (public)
$routes->get('items/(:segment)', 'Emun\ItemController::show/$1',
[
	'as' => 'emun.items.show',
]);

// Render download page (public)
$routes->get('download/(:num)', 'Emun\DownloadController::download/$1',
[
	'as' => 'emun.download',
]);

// Display item thumbnail (public).
$routes->get(
	'items/(:num)/thumbnail',
	'Emun\DownloadController::thumbnail/$1',
	[
		'as' => 'emun.items.thumbnail',
	]
);

// Search page (public)
$routes->get('search', 'Emun\SearchController::index',
[
	'as' => 'emun.search',
]);


// --------------------------------------------------------------------
// Dashboard Routes (All Authenticated Users)
// --------------------------------------------------------------------

$routes->group('dash', ['filter' => 'auth'], static function ($routes) {

	// Dashboard Home
	$routes->get('/', 'Dashboard\DashboardController::index', [
		'as' => 'dashboard',
	]);

	// Profile
	$routes->get('profile', 'Dashboard\ProfileController::index', [
		'as' => 'dashboard.profile.index',
	]);

	$routes->post('profile', 'Dashboard\ProfileController::update', [
		'as' => 'dashboard.profile.update',
	]);
});

// --------------------------------------------------------------------
// Admin Routes
// --------------------------------------------------------------------

$routes->group('dash', ['filter' => ['auth', 'group:admin,superadmin']], static function ($routes) {
	/**
	 * Settings Routes
	 */

	$routes->get('settings', 'Dashboard\SettingsController::index', [
		'as' => 'dashboard.settings.index',
	]);

	$routes->post('settings', 'Dashboard\SettingsController::save', [
		'as' => 'dashboard.settings.save',
	]);


	/**
	 * Collections Routes
	 */

	// Index
	$routes->get('collections', 'Dashboard\CollectionsController::index', [
		'as' => 'dashboard.collections.index',
	]);

	// Create
	$routes->get('collections/create', 'Dashboard\CollectionsController::create', [
		'as' => 'dashboard.collections.create',
	]);

	// Store
	$routes->post('collections', 'Dashboard\CollectionsController::store', [
		'as' => 'dashboard.collections.store',
	]);

	// Edit
	$routes->get('collections/(:num)/edit', 'Dashboard\CollectionsController::edit/$1', [
		'as' => 'dashboard.collections.edit',
	]);

	// Update
	$routes->post('collections/(:num)', 'Dashboard\CollectionsController::update/$1', [
		'as' => 'dashboard.collections.update',
	]);

	// Delete
	$routes->post('collections/(:num)/delete', 'Dashboard\CollectionsController::delete/$1', [
		'as' => 'dashboard.collections.delete',
	]);

	/**
	 * Items Routes
	 */

	// Index
	$routes->get('items', 'Dashboard\ItemController::index', [
		'as' => 'dashboard.items.index',
	]);

	// Batch Draft Upload
	$routes->get('items/upload', 'Dashboard\FileController::uploadBatch', [
		'as' => 'dashboard.items.upload',
	]);

	$routes->post('items/upload', 'Dashboard\FileController::storeBatch', [
		'as' => 'dashboard.items.upload.store',
	]);

	// Create
	$routes->get('items/create', 'Dashboard\ItemController::create', [
		'as' => 'dashboard.items.create',
	]);

	// Store
	$routes->post('items', 'Dashboard\ItemController::store', [
		'as' => 'dashboard.items.store',
	]);

	// Show
	$routes->get('items/(:num)','Dashboard\ItemController::show/$1',[
		'as' => 'dashboard.items.show',
	]);

	// Edit
	$routes->get('items/(:num)/edit', 'Dashboard\ItemController::edit/$1', [
		'as' => 'dashboard.items.edit',
	]);


	// Dashboard item thumbnail
	$routes->get('items/(:num)/thumbnail', 'Dashboard\\ItemController::thumbnail/$1',[
		'as' => 'dashboard.items.thumbnail',
	]);


	// Update
	$routes->post('items/(:num)', 'Dashboard\ItemController::update/$1', [
		'as' => 'dashboard.items.update',
	]);

	// Delete
	$routes->post('items/(:num)/delete', 'Dashboard\ItemController::delete/$1', [
		'as' => 'dashboard.items.delete',
	]);

	// restore
	$routes->post('items/(:num)/restore', 'Dashboard\ItemController::restore/$1', [
		'as' => 'dashboard.items.restore',
	]);

	// Bulk
	$routes->post('items/bulk', 'Dashboard\ItemController::bulk', [
		'as' => 'dashboard.items.bulk',
	]);

	// Index
	$routes->get('items/(:num)/files', 'Dashboard\FileController::index/$1',[
		'as' => 'dashboard.files.index',
	]);

	// Create
	$routes->get('items/(:num)/files/create', 'Dashboard\FileController::create/$1', [
		'as' => 'dashboard.files.create',
	]);

	// Store
	$routes->post('items/(:num)/files', 'Dashboard\FileController::store/$1', [
		'as' => 'dashboard.files.store',
	]);

	// Force delete
	$routes->post('items/(:num)/force-delete', 'Dashboard\ItemController::forceDelete/$1', [
		'as' => 'dashboard.items.force-delete',
	]);

	/**
	 * Theme manager
	 */
	// Themes
	$routes->get('themes', 'Dashboard\ThemeController::index', [
		'as' => 'themes.index',
	]);

	// Themes activated
	$routes->post('themes/activate/(:segment)', 'Dashboard\ThemeController::activate/$1', [
		'as' => 'themes.activate',
	]);

	// Themes Install
	$routes->post('themes/install','Dashboard\ThemeController::install', [
		'as' => 'themes.install',
	]);

	/**
	 * --------------------------------------------------------------------------
	 * Theme Manager Routes
	 * --------------------------------------------------------------------------
	 *
	 * Theme activation, installation and deletion.
	 */
	$routes->post(
		'themes/delete/(:segment)',
		'Dashboard\ThemeController::delete/$1',
		[
			'as' => 'themes.delete',
		]
	);

	/**
	 * --------------------------------------------------------------------------
	 * Theme Screenshot Preview
	 * --------------------------------------------------------------------------
	 *
	 * Screenshot preview
	 */
	$routes->get(
		'themes/screenshot/(:segment)',
		'Dashboard\ThemeController::screenshot/$1',
		[
			'as' => 'themes.screenshot',
		]
	);

	/**
	 * Files Routes
	 */

	// Show
	$routes->get('files/(:num)/view','Dashboard\FileController::view/$1', [
		'as' => 'dashboard.files.view',
	]);

	// Download
	$routes->get('files/(:num)/download','Dashboard\FileController::download/$1', [
		'as' => 'dashboard.files.download',
	]);

	// Edit
	$routes->get('files/(:num)/edit', 'Dashboard\FileController::edit/$1', [
		'as' => 'dashboard.files.edit',
	]);

	// Update
	$routes->post('files/(:num)', 'Dashboard\FileController::update/$1', [
		'as' => 'dashboard.files.update',
	]);

	// Delete
	$routes->post('files/(:num)/delete', 'Dashboard\FileController::delete/$1',	[
		'as' => 'dashboard.files.delete',
	]);

	// Users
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

	// Database configuration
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

// Register all authentication routes provided by CodeIgniter Shield.
// This automatically enables routes such as:
// /login, /register, /logout, /forgot-password, etc.

service('auth')->routes($routes);