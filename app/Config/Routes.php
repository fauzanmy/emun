<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// --------------------------------------------------------------------
// Public Routes
// --------------------------------------------------------------------

$routes->get('/', 'HomeController::index');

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

$routes->group('dash', ['filter' => 'group:admin'], static function ($routes) {

	// Settings
	$routes->get('settings', 'Dashboard\SettingsController::index', [
		'as' => 'dashboard.settings.index',
	]);

	$routes->post('settings', 'Dashboard\SettingsController::save', [
		'as' => 'dashboard.settings.save',
	]);

	// Collections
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

	// Future Admin Modules
	//
	// Users
	// Files
	// Statistics
	// Logs
});

// --------------------------------------------------------------------
// Authentication Routes (CodeIgniter Shield)
// --------------------------------------------------------------------

// Register all authentication routes provided by CodeIgniter Shield.
// This automatically enables routes such as:
// /login, /register, /logout, /forgot-password, etc.

service('auth')->routes($routes);