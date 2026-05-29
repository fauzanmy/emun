<?php

use CodeIgniter\Router\RouteCollection;

/**
 * @var RouteCollection $routes
 */

// Public route
$routes->get('/', 'Home::index');

// Protected routes
$routes->get('/dash', 'Dashboard\SettingsController::index', [
    'filter' => 'auth',
    'as' => 'dashboard',
]);

$routes->get('/settings', 'Dashboard\SettingsController::index', ['filter' => 'auth']);
$routes->post('/settings', 'Dashboard\SettingsController::save', ['filter' => 'auth']);

// Admin routes

// Register all authentication routes provided by CodeIgniter Shield.
// This automatically enables routes such as:
// /login, /register, /logout, /forgot-password, etc.
service('auth')->routes($routes);